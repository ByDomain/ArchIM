<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Behat;

use ArchIM\Contract\Product\ProductContract;
use ArchIM\Product\ProductDefinition;
use ArchIM\Product\ProductRelationship;
use ArchIM\ProductSymfonyBundle\App\AccessKnows;
use ArchIM\ProductSymfonyBundle\App\ProductKernel;
use ArchIM\Testing\JsonSchemaContract;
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
use PHPUnit\Framework\Assert;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Product's HTTP API as a client uses it, through the kernel. Every request and answer is checked against Product's
 * OpenAPI definition, and every definition sent or answered against the precise shape of `product.definitions.json`.
 * Every scenario starts as an administrator holding Product's permissions, unless it says who it is.
 */
final class ProductApiContext implements Context
{
    private const string DEFINITION = '#/$defs/definition';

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

    /** Every scenario starts on an empty database with Product's tables and the kernel's Ecotone tables. */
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
        $this->authorization = 'Bearer ' . new TestIssuer(new NativeClock())->forgedAccessToken(AccessKnows::ADMINISTRATOR, ProductKernel::AUDIENCE);
    }

    /** The caller of the next requests, whatever Access told Product of it. */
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

    /** A product type in pieces with one mandatory feature, `colour`, blue or black; its name is its id unless given. */
    #[Given('the product type :id is drafted')]
    public function aProductTypeIsDrafted(string $id): void
    {
        $this->asAdministrator(fn() => $this->expectSuccess('PUT', \sprintf('/product/v1/definitions/%s/draft', $id), json_encode(self::productType($id), \JSON_THROW_ON_ERROR)));
    }

    #[Given('the product type :id is drafted with:')]
    public function aDefinitionIsDraftedWith(string $id, PyStringNode $body): void
    {
        $this->asAdministrator(fn() => $this->expectSuccess('PUT', \sprintf('/product/v1/definitions/%s/draft', $id), $body->getRaw()));
    }

    #[Given('the package type :id is drafted with:')]
    public function aPackageTypeIsDraftedWith(string $id, PyStringNode $body): void
    {
        $this->aDefinitionIsDraftedWith($id, $body);
    }

    /** Its draft, of the product type drafted with no body when it has none, published as the next version. */
    #[Given('the product type :id is published from :validFrom')]
    public function aProductTypeIsPublished(string $id, string $validFrom): void
    {
        $this->asAdministrator(function () use ($id, $validFrom): void {
            $this->send('GET', \sprintf('/product/v1/definitions/%s/draft', $id));
            if ($this->response()->getStatusCode() === Response::HTTP_NOT_FOUND) {
                $this->aProductTypeIsDrafted($id);
            }
            $this->expectSuccess('POST', \sprintf('/product/v1/definitions/%s/versions', $id), json_encode(['validFrom' => $validFrom], \JSON_THROW_ON_ERROR));
        });
    }

    #[Given('the definition :id is withdrawn from :withdrawnFrom')]
    public function aDefinitionIsWithdrawn(string $id, string $withdrawnFrom): void
    {
        $this->asAdministrator(fn() => $this->expectSuccess('PUT', \sprintf('/product/v1/definitions/%s/withdrawal', $id), json_encode(['withdrawnFrom' => $withdrawnFrom], \JSON_THROW_ON_ERROR)));
    }

    #[Given('the relationship :relationshipId is added with:')]
    public function aRelationshipIsAdded(string $relationshipId, PyStringNode $body): void
    {
        $this->asAdministrator(fn() => $this->expectSuccess('PUT', \sprintf('/product/v1/relationships/%s', $relationshipId), $body->getRaw()));
    }

    #[Given('the relationship :relationshipId is ended at :validTo')]
    public function aRelationshipIsEnded(string $relationshipId, string $validTo): void
    {
        $this->asAdministrator(fn() => $this->expectSuccess('PUT', \sprintf('/product/v1/relationships/%s/end', $relationshipId), json_encode(['validTo' => $validTo], \JSON_THROW_ON_ERROR)));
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

    /** The product type of `the product type :id is drafted`, as the body of a request. */
    #[When('I send a :method request to :path with the product type :id')]
    public function sendTheProductType(string $method, string $path, string $id): void
    {
        $this->send($method, $path, json_encode(self::productType($id), \JSON_THROW_ON_ERROR));
    }

    /** The product type of `the product type :id is drafted`, with the fields given replaced (JSON, merged). */
    #[When('I send a :method request to :path with the product type :id changed to:')]
    public function sendTheProductTypeChanged(string $method, string $path, string $id, PyStringNode $changes): void
    {
        $this->send($method, $path, json_encode(array_replace(self::productType($id), self::json($changes->getRaw())), \JSON_THROW_ON_ERROR));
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

    /** The body is the product type of `the product type :id is drafted`. */
    #[Then('the response body is the product type :id')]
    public function theBodyIsTheProductType(string $id): void
    {
        Assert::assertEquals(self::productType($id), $this->body(), (string) $this->response()->getContent());
    }

    /** A field of the body, by its path (`definition.versionNumber`, `versions.0.validTo`), as JSON: `1`, `null`, `[]`. */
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

    #[Then('the response field :path has :count items')]
    public function theFieldHas(string $path, int $count): void
    {
        $field = $this->field($path);
        Assert::assertIsArray($field, $path);
        Assert::assertCount($count, $field, $path);
    }

    /** An empty object, `{}`, as a client reads it: decoded into PHP arrays it cannot be told from `[]`. */
    #[Then('the response field :path is an empty object')]
    public function theFieldIsAnEmptyObject(string $path): void
    {
        $field = json_decode((string) $this->response()->getContent(), flags: \JSON_THROW_ON_ERROR);
        foreach (explode('.', $path) as $key) {
            Assert::assertIsObject($field, $path);
            $field = $field->{$key};
        }

        Assert::assertEquals(new \stdClass(), $field, $path);
    }

    #[Then('the response field :path is:')]
    public function theFieldIsTheJson(string $path, PyStringNode $json): void
    {
        Assert::assertEquals(json_decode($json->getRaw(), true, flags: \JSON_THROW_ON_ERROR), $this->field($path), $path);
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

    #[Then('Product recorded :count events for :id')]
    public function eventsRecorded(int $count, string $id): void
    {
        Assert::assertCount($count, $this->storedEvents(ProductDefinition::STREAM, $id));
    }

    #[Then('Product recorded :count events for the relationship :id')]
    public function relationshipEventsRecorded(int $count, string $id): void
    {
        Assert::assertCount($count, $this->storedEvents(ProductRelationship::STREAM, $id));
    }

    /** @return list<string> the names of the aggregate's events, in order */
    private function storedEvents(string $stream, string $id): array
    {
        $table = $this->connection->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [$stream]);

        return $table === false ? [] : $this->connection->fetchFirstColumn(\sprintf('SELECT event_name FROM %s WHERE metadata->>\'_aggregate_id\' = ? ORDER BY no', self::identifier((string) $table)), [$id]);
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

    /** @return array<string, mixed> */
    private static function productType(string $id): array
    {
        return [
            'kind' => 'PRODUCT_TYPE',
            'id' => ['type' => 'TEXT', 'value' => $id],
            'name' => $id,
            'description' => 'A ballpoint pen',
            'metadata' => [['key' => 'category', 'value' => 'writing-instruments']],
            'applicability' => ['type' => 'alwaysTrue'],
            'trackingStrategy' => 'IDENTICAL',
            'preferredUnit' => ['symbol' => 'pcs', 'name' => 'pieces'],
            'features' => [['name' => 'colour', 'mandatory' => true, 'constraint' => ['type' => 'ALLOWED_VALUES', 'allowedValues' => ['blue', 'black']]]],
        ];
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
        $validator = new ValidatorBuilder()->fromYamlFile((string) realpath(ProductContract::OPENAPI));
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
            Assert::fail(\sprintf("%s %s does not follow Product's OpenAPI definition:\n%s\n%s", $request->getMethod(), $request->getRequestUri(), implode("\n", $reasons), (string) $response->getContent()));
        }
        if ($response->isSuccessful()) {
            $this->checkDefinitions($request, $response);
        }
    }

    /** What OpenAPI cannot say of a definition sent or answered, `product.definitions.json` says. */
    private function checkDefinitions(Request $request, Response $response): void
    {
        $schema = ProductContract::PUBLIC_EVENTS . 'product.definitions.json';
        $isDraft = str_ends_with($request->getPathInfo(), '/draft');
        if ($isDraft && $request->getMethod() === 'PUT') {
            JsonSchemaContract::assertMatches($schema, self::json((string) $request->getContent()), self::DEFINITION);
        }
        if ($response->getStatusCode() === Response::HTTP_NO_CONTENT) {
            return;
        }
        $body = $this->body();
        $definitions = match (true) {
            $isDraft => [$body],
            isset($body['versions']) && \is_array($body['versions']) => array_column($body['versions'], 'definition'),
            isset($body['definition']) && \is_array($body['definition']) => [$body['definition']],
            default => [],
        };
        foreach ($definitions as $definition) {
            JsonSchemaContract::assertMatches($schema, $definition, self::DEFINITION);
        }
    }

    /** `null` for a request to no operation of the definition, which can only be answered `404` or `405`. */
    private function operation(\cebe\openapi\spec\OpenApi $definition, Request $request, Response $response): ?OperationAddress
    {
        $operations = new PathFinder($definition, $request->getPathInfo(), $request->getMethod())->search();
        if ($operations === [] && \in_array($response->getStatusCode(), [Response::HTTP_NOT_FOUND, Response::HTTP_METHOD_NOT_ALLOWED], true)) {
            return null;
        }
        Assert::assertCount(1, $operations, \sprintf("%s %s is not in Product's OpenAPI definition", $request->getMethod(), $request->getPathInfo()));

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
