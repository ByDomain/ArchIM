<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Behat;

use ArchIM\Contract\Crm\CrmContract;
use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Crm\Interaction;
use ArchIM\Crm\Opportunity;
use ArchIM\Crm\PublishedLanguage\Distributed\CrmReplies;
use ArchIM\Crm\PublishedLanguage\LeadId;
use ArchIM\CrmSymfonyBundle\App\AccessKnows;
use ArchIM\CrmSymfonyBundle\App\CrmKernel;
use ArchIM\CrmSymfonyBundle\App\OwnersTell;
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
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * CRM's HTTP API as a client uses it, through the kernel, with Party's public events arriving as they would over the
 * Distributed Bus. Every request and answer is checked against CRM's OpenAPI definition. Every scenario starts as an
 * administrator holding CRM's permissions, unless it says who it is.
 */
final class CrmApiContext implements Context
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

    /** Every scenario starts on an empty database with CRM's tables and the kernel's Ecotone tables. */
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
        $this->authorization = 'Bearer ' . new TestIssuer(new NativeClock())->forgedAccessToken(AccessKnows::ADMINISTRATOR, CrmKernel::AUDIENCE);
    }

    /** The caller of the next requests, whatever Access told CRM of it. */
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

    #[Given('Party registered the person :party')]
    public function personRegistered(string $party): void
    {
        OwnersTell::personRegistered($this->kernel, $party);
    }

    #[Given('Party registered the organisation :party named :name')]
    public function organizationRegistered(string $party, string $name): void
    {
        OwnersTell::organizationRegistered($this->kernel, $party, $name);
    }

    #[Given('Party erased the personal data of :party')]
    public function personalDataErased(string $party): void
    {
        OwnersTell::personalDataErased($this->kernel, $party, '2026-12-14T11:00:00.000000+00:00');
    }

    #[Given('the interaction :interactionId is recorded with:')]
    public function anInteractionIsRecorded(string $interactionId, PyStringNode $body): void
    {
        $this->asAdministrator(fn() => $this->expectSuccess('PUT', \sprintf('/crm/v1/interactions/%s', $interactionId), $body->getRaw()));
    }

    #[Given('the consent of :person to :purpose through :channel is given with:')]
    public function aConsentIsGiven(string $person, string $purpose, string $channel, PyStringNode $body): void
    {
        $this->asAdministrator(fn() => $this->expectSuccess('PUT', \sprintf('/crm/v1/consents/%s/%s/%s', $person, $purpose, $channel), $body->getRaw()));
    }

    #[Given('the opportunity :opportunityId is opened with:')]
    public function anOpportunityIsOpened(string $opportunityId, PyStringNode $body): void
    {
        $this->asAdministrator(fn() => $this->expectSuccess('PUT', \sprintf('/crm/v1/opportunities/%s', $opportunityId), $body->getRaw()));
    }

    #[Given('the lead :leadId is captured with:')]
    public function aLeadIsCaptured(string $leadId, PyStringNode $body): void
    {
        $this->asAdministrator(fn() => $this->expectSuccess('PUT', \sprintf('/crm/v1/leads/%s', $leadId), $body->getRaw()));
    }

    #[Given('the lead :leadId is qualified')]
    public function aLeadIsQualified(string $leadId): void
    {
        $this->asAdministrator(fn() => $this->expectSuccess('PUT', \sprintf('/crm/v1/leads/%s/qualification', $leadId)));
    }

    /** Party's answer to registering the party a lead becomes: `registered`, or `refused` for a reason. */
    #[Given('Party answers the registration of the party of the lead :leadId: :outcome')]
    public function partyAnswersTheRegistration(string $leadId, string $outcome): void
    {
        [$outcome, $reason] = str_starts_with($outcome, 'refused: ') ? ['refused', substr($outcome, 9)] : [$outcome, null];
        OwnersTell::answered($this->kernel, CrmReplies::LEAD_PARTY_REGISTERED, 'leadId', $leadId, [
            'command' => 'party.register_person',
            'partyId' => (string) LeadId::ofString($leadId)->partyItBecomes(),
            'outcome' => $outcome,
            'reason' => $reason,
        ]);
    }

    #[Given('Party answers making the party :party of the opportunity :opportunityId a client: :outcome')]
    public function partyAnswersTheClientRole(string $party, string $opportunityId, string $outcome): void
    {
        OwnersTell::answered($this->kernel, CrmReplies::OPPORTUNITY_CLIENT_ROLE, 'opportunityId', $opportunityId, ['command' => 'party.add_role', 'partyId' => $party, 'outcome' => $outcome, 'reason' => null]);
    }

    /** The commands to Party waiting on CRM's forwarding channel, which sends them over the Distributed Bus. */
    #[Then('CRM sent Party :count commands')]
    public function commandsSentToParty(int $count): void
    {
        Assert::assertSame($count, (int) $this->connection->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [CrmConfig::PARTY_COMMANDS]));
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

    /** A field of the body, by its path (`entries.0.status`), as JSON: `1`, `null`, `[]`. */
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

    /** A detail holding quotes, which a step's argument cannot. */
    #[Then('the response is a :status :type problem saying:')]
    public function theResponseIsAProblemSayingText(int $status, string $type, PyStringNode $detail): void
    {
        $this->theResponseIsAProblem($status, $type, $detail->getRaw());
    }

    #[Then('CRM recorded :count events for the interaction :id')]
    public function interactionEventsRecorded(int $count, string $id): void
    {
        $table = $this->connection->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [Interaction::STREAM]);
        $events = $table === false ? [] : $this->connection->fetchFirstColumn(\sprintf('SELECT event_name FROM %s WHERE metadata->>\'_aggregate_id\' = ? ORDER BY no', self::quoted((string) $table)), [$id]);

        Assert::assertCount($count, $events);
    }

    #[Then('CRM recorded :count events for the opportunity :id')]
    public function opportunityEventsRecorded(int $count, string $id): void
    {
        $table = $this->connection->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [Opportunity::STREAM]);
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

    private function expectSuccess(string $method, string $path, ?string $body = null): void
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
        $validator = new ValidatorBuilder()->fromYamlFile((string) realpath(CrmContract::OPENAPI));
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
            Assert::fail(\sprintf("%s %s does not follow CRM's OpenAPI definition:\n%s\n%s", $request->getMethod(), $request->getRequestUri(), implode("\n", $reasons), (string) $response->getContent()));
        }
    }

    /** `null` for a request to no operation of the definition, which can only be answered `404` or `405`. */
    private function operation(\cebe\openapi\spec\OpenApi $definition, Request $request, Response $response): ?OperationAddress
    {
        $operations = new PathFinder($definition, $request->getPathInfo(), $request->getMethod())->search();
        if ($operations === [] && \in_array($response->getStatusCode(), [Response::HTTP_NOT_FOUND, Response::HTTP_METHOD_NOT_ALLOWED], true)) {
            return null;
        }
        Assert::assertCount(1, $operations, \sprintf("%s %s is not in CRM's OpenAPI definition", $request->getMethod(), $request->getPathInfo()));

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
