<?php

declare(strict_types=1);

namespace ArchIM\AccessSymfonyBundle\Behat;

use ArchIM\Access\Account;
use ArchIM\Access\Infrastructure\ReadModel\AccountsProjection;
use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\Subject;
use ArchIM\AccessSymfonyBundle\App\AccessKernel;
use ArchIM\Contract\Access\AccessContract;
use ArchIM\Testing\Token\TestIssuer;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Hook\BeforeScenario;
use Behat\Step\Then;
use Behat\Step\When;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use League\OpenAPIValidation\PSR7\Exception\ValidationFailed;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\PathFinder;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Assert;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Access's HTTP API through the kernel, without a server, with access tokens signed by the test issuer
 * (`TestIssuer`), whose keys the test kernel's firewall trusts. Every response is checked against Access's OpenAPI
 * definition, and so is every request Access accepted (a `2xx`). `{account of <subject>}` in an expected answer stands
 * for the id of the account of that subject at the test issuer.
 */
final class AccessApiContext implements Context
{
    private static bool $databaseExists = false;

    private ?Response $response = null;

    public function __construct(
        private readonly KernelInterface $kernel,
        private readonly Connection $connection,
    ) {}

    /** Every scenario starts on an empty database with Access's tables and the kernel's Ecotone tables. */
    #[BeforeScenario]
    public function emptyDatabase(): void
    {
        $this->createDatabase();
        $this->connection->executeStatement('DROP SCHEMA public CASCADE');
        $this->connection->executeStatement('CREATE SCHEMA public');
        $this->console(['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $this->console(['command' => 'ecotone:migration:database:setup', '--initialize' => true]);
    }

    #[When('I send a :method request to :path')]
    public function sendWithoutToken(string $method, string $path): void
    {
        $this->send($method, $path, null);
    }

    #[When(':subject sends a :method request to :path')]
    public function sendAsSubject(string $subject, string $method, string $path): void
    {
        $this->send($method, $path, $this->issuer()->accessToken($subject, AccessKernel::AUDIENCE));
    }

    /** The test issuer's key, but an issuer the firewall accepts and Access does not trust. */
    #[When(':subject of the untrusted issuer sends a :method request to :path')]
    public function sendAsUntrustedSubject(string $subject, string $method, string $path): void
    {
        $this->send($method, $path, new TestIssuer(new FixedClock(), AccessKernel::UNTRUSTED_ISSUER)->accessToken($subject, AccessKernel::AUDIENCE));
    }

    #[When(':subject sends a :method request to :path with a token for :audience')]
    public function sendForAudience(string $subject, string $method, string $path, string $audience): void
    {
        $this->send($method, $path, $this->issuer()->accessToken($subject, $audience));
    }

    #[When(':subject sends a :method request to :path with an expired token')]
    public function sendExpired(string $subject, string $method, string $path): void
    {
        $this->send($method, $path, $this->issuer()->accessToken($subject, AccessKernel::AUDIENCE, lifetime: -60));
    }

    #[When(':subject sends a :method request to :path with a token of another key')]
    public function sendWithAnotherKey(string $subject, string $method, string $path): void
    {
        $this->send($method, $path, $this->issuer()->forgedAccessToken($subject, AccessKernel::AUDIENCE));
    }

    #[When('I send a :method request to :path with the token :token')]
    public function sendWithToken(string $method, string $path, string $token): void
    {
        $this->send($method, $path, $token);
    }

    #[Then('the response status is :status')]
    public function theStatusIs(int $status): void
    {
        Assert::assertSame($status, $this->response()->getStatusCode(), (string) $this->response()->getContent());
    }

    #[Then('the response header :header is :value')]
    public function theHeaderIs(string $header, string $value): void
    {
        Assert::assertSame($value, $this->response()->headers->get($header));
    }

    /** The whole body, as JSON: objects compared whatever the order of their members, lists in their order. */
    #[Then('the response body is:')]
    public function theBodyIs(PyStringNode $expected): void
    {
        Assert::assertEquals(self::json($this->withAccounts($expected->getRaw())), $this->body(), (string) $this->response()->getContent());
    }

    #[Then('the response is a :status :type problem')]
    public function theResponseIsAProblem(int $status, string $type): void
    {
        $this->theStatusIs($status);
        Assert::assertSame('application/problem+json', $this->response()->headers->get('Content-Type'));
        $problem = $this->body();
        Assert::assertSame($type === 'about:blank' ? $type : 'https://archim.bydomain/problem/' . $type, $problem['type'] ?? null);
        Assert::assertSame($status, $problem['status'] ?? null);
        Assert::assertArrayNotHasKey('detail', $problem, 'a problem of authentication tells nothing more');
    }

    #[Then('Access recorded :count events for the account of :subject')]
    public function accountRecorded(int $count, string $subject): void
    {
        $table = $this->connection->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [Account::STREAM]);
        $recorded = $table === false ? 0 : (int) $this->connection->fetchOne(\sprintf('SELECT count(*) FROM %s WHERE metadata->>\'_aggregate_id\' = ?', self::identifier((string) $table)), [self::accountOf($subject)]);

        Assert::assertSame($count, $recorded);
    }

    #[Then('Access holds no account')]
    public function noAccount(): void
    {
        Assert::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM ' . AccountsProjection::ACCOUNTS));
    }

    private function send(string $method, string $path, ?string $token): void
    {
        $server = ['HTTP_ACCEPT' => 'application/json'] + ($token === null ? [] : ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
        $request = Request::create($path, $method, server: $server);
        $this->response = $this->kernel->handle($request);
        $this->checkAgainstDefinition($request, $this->response);
    }

    private function issuer(): TestIssuer
    {
        return new TestIssuer(new FixedClock());
    }

    private static function accountOf(string $subject): string
    {
        return (string) AccountId::of(Issuer::of(TestIssuer::DEFAULT_ISSUER), Subject::of($subject));
    }

    private function withAccounts(string $text): string
    {
        return preg_replace_callback('/\{account of ([^{}"]+)\}/', static fn(array $match): string => self::accountOf($match[1]), $text) ?? $text;
    }

    private function response(): Response
    {
        return $this->response ?? throw new \LogicException('No request was sent');
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        return self::json((string) $this->response()->getContent());
    }

    /** A PostgreSQL identifier, quoted as every DBAL 4 release can (`quoteSingleIdentifier()` came only with 4.3). */
    private static function identifier(string $name): string
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }

    /** @return array<string, mixed> */
    private static function json(string $json): array
    {
        $decoded = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        Assert::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function checkAgainstDefinition(Request $request, Response $response): void
    {
        $validator = new ValidatorBuilder()->fromYamlFile((string) realpath(AccessContract::OPENAPI));
        $psr = new PsrHttpFactory(new Psr17Factory(), new Psr17Factory(), new Psr17Factory(), new Psr17Factory());
        $psrRequest = $psr->createRequest($request);
        try {
            $operation = $response->isSuccessful()
                ? $validator->getServerRequestValidator()->validate($psrRequest)
                : $this->operation($validator->getServerRequestValidator()->getSchema(), $request, $response);
            if ($operation !== null) {
                $validator->getResponseValidator()->validate($operation, $psr->createResponse($response));
            }
        } catch (ValidationFailed $failure) {
            $reasons = [];
            for ($error = $failure; $error !== null; $error = $error->getPrevious()) {
                $reasons[] = $error->getMessage();
            }
            Assert::fail(\sprintf("%s %s does not follow Access's OpenAPI definition:\n%s\n%s", $request->getMethod(), $request->getRequestUri(), implode("\n", $reasons), (string) $response->getContent()));
        }
    }

    /** `null` for a request to no operation of the definition, which can only be answered `404` or `405`. */
    private function operation(\cebe\openapi\spec\OpenApi $definition, Request $request, Response $response): ?OperationAddress
    {
        $operations = new PathFinder($definition, $request->getPathInfo(), $request->getMethod())->search();
        if ($operations === [] && \in_array($response->getStatusCode(), [Response::HTTP_NOT_FOUND, Response::HTTP_METHOD_NOT_ALLOWED], true)) {
            return null;
        }
        Assert::assertCount(1, $operations, \sprintf("%s %s is not in Access's OpenAPI definition", $request->getMethod(), $request->getPathInfo()));

        return $operations[0];
    }

    private function createDatabase(): void
    {
        if (self::$databaseExists) {
            return;
        }
        $params = $this->connection->getParams();
        $server = DriverManager::getConnection(['dbname' => 'postgres'] + $params);
        $database = (string) ($params['dbname'] ?? BehatKernel::DATABASE);
        if ($server->fetchOne('SELECT 1 FROM pg_database WHERE datname = ?', [$database]) === false) {
            $server->executeStatement('CREATE DATABASE ' . self::identifier($database));
        }
        $server->close();
        self::$databaseExists = true;
    }

    /** @param array<string, mixed> $input */
    private function console(array $input): void
    {
        $application = new Application($this->kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        Assert::assertSame(0, $application->run(new ArrayInput($input), $output), $output->fetch());
    }
}
