<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle\Behat;

use ArchIM\Contract\ProductAttribution\ProductAttributionContract;
use ArchIM\ProductAttribution\ProductPartyLink;
use ArchIM\ProductAttributionSymfonyBundle\App\AccessKnows;
use ArchIM\ProductAttributionSymfonyBundle\App\OwnersTell;
use ArchIM\ProductAttributionSymfonyBundle\App\ProductAttributionKernel;
use ArchIM\Testing\Behat\Assert;
use ArchIM\Testing\Token\TestIssuer;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Hook\BeforeScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use League\OpenAPIValidation\PSR7\Exception\ValidationFailed;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\PathFinder;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use Nyholm\Psr7\Factory\Psr17Factory;
use Ramsey\Uuid\Uuid;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Product attribution's HTTP API as a client uses it, through the kernel, with Party's and Product's public events
 * arriving as they would over the Distributed Bus. Every request and answer is checked against Product attribution's
 * OpenAPI definition. Every scenario starts as an administrator holding Product attribution's permissions, unless it
 * says who it is.
 */
final class ProductAttributionApiContext implements Context
{
    private static bool $databaseExists = false;

    private ?Response $response = null;

    /** The `Authorization` header of the requests; none sends none. */
    private ?string $authorization = null;

    /** @var array<string, int> subject => the roles made for it so far */
    private array $roles = [];

    public function __construct(
        private readonly KernelInterface $kernel,
        private readonly Connection $connection,
    ) {}

    /** Every scenario starts on an empty database with Product attribution's tables and the kernel's Ecotone tables. */
    #[BeforeScenario]
    public function emptyDatabase(): void
    {
        $this->createDatabase();
        $this->connection->executeStatement('DROP SCHEMA public CASCADE');
        $this->connection->executeStatement('CREATE SCHEMA public');
        $this->console(['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $this->console(['command' => 'ecotone:migration:database:setup', '--initialize' => true]);
        $this->authorization = AccessKnows::administrator($this->kernel);
    }

    #[Given('I send requests without an access token')]
    public function withoutAToken(): void
    {
        $this->authorization = null;
    }

    #[Given('I send requests with a forged access token')]
    public function withAForgedToken(): void
    {
        $this->authorization = 'Bearer ' . new TestIssuer(new NativeClock())->forgedAccessToken(AccessKnows::ADMINISTRATOR, ProductAttributionKernel::AUDIENCE);
    }

    /** The caller of the next requests, whatever Access told Product attribution of it. */
    #[Given('I am :subject')]
    public function iAm(string $subject): void
    {
        $this->authorization = AccessKnows::bearer($subject);
    }

    #[Given(':subject is an active account')]
    public function anActiveAccount(string $subject): void
    {
        AccessKnows::account($this->kernel, $subject);
    }

    #[Given(':subject is suspended')]
    public function suspended(string $subject): void
    {
        AccessKnows::suspended($this->kernel, $subject);
    }

    /** A role of its own, holding the permissions (comma separated), granted everywhere. */
    #[Given(':subject holds :permissions')]
    public function holds(string $subject, string $permissions): void
    {
        $role = \sprintf('role-%d-of-%s', $this->roles[$subject] = ($this->roles[$subject] ?? 0) + 1, $subject);
        AccessKnows::role($this->kernel, $role, $permissions === 'nothing' ? [] : array_map(trim(...), explode(',', $permissions)));
        AccessKnows::grant($this->kernel, $subject, $role);
    }

    #[Given('Party registered the organization :partyId')]
    public function partyRegistered(string $partyId): void
    {
        OwnersTell::organizationRegistered($this->kernel, $partyId);
    }

    /** Its identifier a UUID when the id is one, a text otherwise. */
    #[Given('Product published the product type :id from :validFrom')]
    public function productPublished(string $id, string $validFrom): void
    {
        $identifier = self::identifier($id);
        OwnersTell::productTypePublished($this->kernel, $identifier['type'], $identifier['value'], $validFrom);
    }

    #[Given('Product withdrew the product type :id from :withdrawnFrom')]
    public function productWithdrawn(string $id, string $withdrawnFrom): void
    {
        OwnersTell::productTypeWithdrawn($this->kernel, $id, $withdrawnFrom);
    }

    #[Given('Product composed :assembly of :component from :validFrom')]
    public function productComposed(string $assembly, string $component, string $validFrom): void
    {
        OwnersTell::composed($this->kernel, self::identifier($assembly), self::identifier($component), $validFrom);
    }

    #[Given('the link :linkId is added with:')]
    public function aLinkIsAdded(string $linkId, PyStringNode $body): void
    {
        $this->asAdministrator(fn() => $this->expectSuccess('PUT', \sprintf('/product-attribution/v1/links/%s', $linkId), $body->getRaw()));
    }

    #[Given('the link :linkId is ended at :validTo')]
    public function aLinkIsEnded(string $linkId, string $validTo): void
    {
        $this->asAdministrator(fn() => $this->expectSuccess('PUT', \sprintf('/product-attribution/v1/links/%s/end', $linkId), json_encode(['validTo' => $validTo], \JSON_THROW_ON_ERROR)));
    }

    #[When('I send a :method request to :path')]
    public function sendWithoutBody(string $method, string $path): void
    {
        $this->send($method, $path);
    }

    #[When('I send a :method request to :path with body:')]
    public function sendWithBody(string $method, string $path, PyStringNode $body): void
    {
        $this->send($method, $path, $body->getRaw());
    }

    #[Then('the response status is :status')]
    public function theStatusIs(int $status): void
    {
        Assert::assertSame($status, $this->response()->getStatusCode(), (string) $this->response()->getContent());
    }

    #[Then('the access token is refused as invalid')]
    public function refusedAsInvalid(): void
    {
        $this->theResponseIsAProblemWithoutDetail(401, 'about:blank');
        $this->theHeaderIs('WWW-Authenticate', 'Bearer error="invalid_token"');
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
        Assert::assertEquals(self::json($expected->getRaw()), $this->body(), (string) $this->response()->getContent());
    }

    /** A field of the body, by its path (`links.0.validTo`), as JSON: `1`, `null`, `[]`. */
    #[Then('the response field :path is :value')]
    public function theFieldIs(string $path, string $value): void
    {
        Assert::assertSame(json_decode($value, true, flags: \JSON_THROW_ON_ERROR), $this->field($path), $path);
    }

    #[Then('the response field :path is the text :text')]
    public function theFieldIsTheText(string $path, string $text): void
    {
        Assert::assertSame($text, $this->field($path), $path);
    }

    #[Then('the response field :path is:')]
    public function theFieldIsTheJson(string $path, PyStringNode $json): void
    {
        Assert::assertEquals(json_decode($json->getRaw(), true, flags: \JSON_THROW_ON_ERROR), $this->field($path), $path);
    }

    #[Then('the response field :path has :count items')]
    public function theFieldHas(string $path, int $count): void
    {
        $field = $this->field($path);
        Assert::assertIsArray($field, $path);
        Assert::assertCount($count, $field, $path);
    }

    #[Then('the response is a :status :type problem')]
    public function theResponseIsAProblemWithoutDetail(int $status, string $type): void
    {
        $this->theStatusIs($status);
        Assert::assertSame('application/problem+json', $this->response()->headers->get('Content-Type'));
        $problem = $this->body();
        Assert::assertSame($type === 'about:blank' ? $type : 'https://archim.bydomain/problem/' . $type, $problem['type'] ?? null);
        Assert::assertSame($status, $problem['status'] ?? null);
    }

    #[Then('the response is a :status :type problem saying :detail')]
    public function theResponseIsAProblem(int $status, string $type, string $detail): void
    {
        $this->theResponseIsAProblemWithoutDetail($status, $type);
        Assert::assertSame($detail, $this->body()['detail'] ?? null);
    }

    #[Then('Product attribution recorded :count events for the link :id')]
    public function linkEventsRecorded(int $count, string $id): void
    {
        $table = $this->connection->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [ProductPartyLink::STREAM]);
        $events = $table === false ? [] : $this->connection->fetchFirstColumn(\sprintf('SELECT event_name FROM %s WHERE metadata->>\'_aggregate_id\' = ? ORDER BY no', self::quoted((string) $table)), [$id]);

        Assert::assertCount($count, $events);
    }

    private function field(string $path): mixed
    {
        $field = $this->body();
        foreach (explode('.', $path) as $key) {
            Assert::assertIsArray($field, $path);
            Assert::assertArrayHasKey($key, $field, \sprintf('%s in %s', $path, (string) $this->response()->getContent()));
            $field = $field[$key];
        }

        return $field;
    }

    private function send(string $method, string $path, ?string $body = null): void
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($this->authorization !== null) {
            $server['HTTP_AUTHORIZATION'] = $this->authorization;
        }
        $request = Request::create($path, $method, server: $server, content: $body);
        $this->response = $this->kernel->handle($request);
        $this->checkAgainstDefinition($request, $this->response);
    }

    private function expectSuccess(string $method, string $path, string $body): void
    {
        $this->send($method, $path, $body);
        Assert::assertTrue($this->response()->isSuccessful(), \sprintf('%s %s: %s', $method, $path, (string) $this->response()->getContent()));
    }

    /** A step of the scenario's setting, made as the administrator whoever the scenario is at. */
    private function asAdministrator(\Closure $step): void
    {
        $caller = $this->authorization;
        $this->authorization = AccessKnows::bearer(AccessKnows::ADMINISTRATOR);
        try {
            $step();
        } finally {
            $this->authorization = $caller;
        }
    }

    /** @return array{type: string, value: string} a product identifier as Product publishes it: a UUID when it is one */
    private static function identifier(string $id): array
    {
        return ['type' => Uuid::isValid($id) ? 'UUID' : 'TEXT', 'value' => $id];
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
    private static function quoted(string $name): string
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
        $validator = new ValidatorBuilder()->fromYamlFile((string) realpath(ProductAttributionContract::OPENAPI));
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
            Assert::fail(\sprintf("%s %s does not follow Product attribution's OpenAPI definition:\n%s\n%s", $request->getMethod(), $request->getRequestUri(), implode("\n", $reasons), (string) $response->getContent()));
        }
    }

    /** `null` for a request to no operation of the definition, which can only be answered `404` or `405`. */
    private function operation(\cebe\openapi\spec\OpenApi $definition, Request $request, Response $response): ?OperationAddress
    {
        $operations = new PathFinder($definition, $request->getPathInfo(), $request->getMethod())->search();
        if ($operations === [] && \in_array($response->getStatusCode(), [Response::HTTP_NOT_FOUND, Response::HTTP_METHOD_NOT_ALLOWED], true)) {
            return null;
        }
        Assert::assertCount(1, $operations, \sprintf("%s %s is not in Product attribution's OpenAPI definition", $request->getMethod(), $request->getPathInfo()));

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
            $server->executeStatement('CREATE DATABASE ' . self::quoted($database));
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
