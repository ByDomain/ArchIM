<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle;

use ArchIM\Messaging\MessageHeaders;
use ArchIM\SecuritySymfonyBundle\App\DemoController;
use ArchIM\SecuritySymfonyBundle\App\SecurityKernel;
use ArchIM\SecuritySymfonyBundle\Ecotone\AccessEvents;
use ArchIM\SecuritySymfonyBundle\Ecotone\AccessEventsContractTest;
use ArchIM\SecuritySymfonyBundle\Ecotone\CatalogueSender;
use ArchIM\SecuritySymfonyBundle\Ecotone\SecurityContext;
use ArchIM\SecuritySymfonyBundle\Http\ApiFirewall;
use ArchIM\SecuritySymfonyBundle\User\AccountIdentity;
use ArchIM\SecuritySymfonyBundle\User\Caller;
use ArchIM\SecuritySymfonyBundle\User\HeldPermission;
use ArchIM\SecuritySymfonyBundle\User\Users;
use ArchIM\Testing\JsonSchemaContract;
use ArchIM\Testing\Kernel\ExceptionHandlers;
use ArchIM\Testing\Token\TestIssuer;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Ecotone\Amqp\Distribution\AmqpDistributionModule;
use Ecotone\Messaging\Config\ConfiguredMessagingSystem;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Modelling\EventBus;
use Enqueue\AmqpExt\AmqpConnectionFactory;
use Interop\Amqp\AmqpQueue;
use Interop\Amqp\AmqpTopic;
use Interop\Amqp\Impl\AmqpBind;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The security bundle in a kernel on PostgreSQL: Access's public events projected on `security.access_events`, and a
 * module's API (`DemoController`) answering the caller the projection knows.
 */
#[Group('integration')]
final class SecurityBundleIntegrationTest extends TestCase
{
    private const string ROLE = 'reader';

    private const string OTHER_ROLE = 'other-reader';

    private ExceptionHandlers $exceptionHandlers;

    private SecurityKernel $kernel;

    private int $version = 0;

    protected function setUp(): void
    {
        $this->exceptionHandlers = ExceptionHandlers::snapshot();
        self::createDatabase();
        $this->kernel = new SecurityKernel();
        $this->kernel->boot();
        $this->connection()->executeStatement('DROP SCHEMA public CASCADE');
        $this->connection()->executeStatement('CREATE SCHEMA public');
        $this->console(['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $this->console(['command' => 'ecotone:migration:database:setup', '--initialize' => true]);
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
        $this->exceptionHandlers->restore();
    }

    #[Test]
    public function an_active_account_holding_the_permission_everywhere_is_let_in(): void
    {
        $this->accessKnows('anna', 'active', [['role' => self::ROLE, 'resource' => null]], ['demo.view'], party: '4b9c3c1e-3f5e-4a43-9c55-1b1f3c0d2a10');

        $response = $this->get('/items', 'anna');

        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame(['items' => [], 'account' => AccountIdentity::of(TestIssuer::DEFAULT_ISSUER, 'anna'), 'party' => '4b9c3c1e-3f5e-4a43-9c55-1b1f3c0d2a10'], json_decode((string) $response->getContent(), true));
        self::assertSame(200, $this->get('/items/7', 'anna')->getStatusCode(), 'a grant everywhere holds on every resource');
    }

    #[Test]
    public function a_caller_holding_nothing_is_refused_without_a_reason(): void
    {
        $this->accessKnows('anna', 'active', [['role' => self::ROLE, 'resource' => null]], ['demo.change']);
        $this->accessKnows('bob', 'suspended', [['role' => self::OTHER_ROLE, 'resource' => null]], ['demo.view']);

        foreach (['anna' => 'a permission it does not hold', 'bob' => 'a suspended account'] as $subject => $case) {
            $response = $this->get('/items', $subject);
            self::assertSame(403, $response->getStatusCode(), $case);
            self::assertSame('application/problem+json', $response->headers->get('Content-Type'), $case);
            self::assertSame(['type' => 'about:blank', 'title' => 'Forbidden', 'status' => 403], json_decode((string) $response->getContent(), true), $case);
        }
    }

    /** A registration reaches the module once projected: until then the client is told to retry (ADR 0017). */
    #[Test]
    public function an_account_not_known_yet_is_told_so(): void
    {
        $response = $this->get('/items', 'carl');

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
        self::assertSame([
            'type' => ApiFirewall::ACCOUNT_NOT_KNOWN,
            'title' => 'Account not known',
            'status' => 403,
            'detail' => 'This module does not know the account yet: register it through Access, then retry shortly after',
        ], json_decode((string) $response->getContent(), true));

        $this->accessKnows('carl', 'active', [['role' => self::ROLE, 'resource' => null]], ['demo.view']);
        self::assertSame(200, $this->get('/items', 'carl')->getStatusCode(), 'once projected');
    }

    #[Test]
    public function a_grant_on_one_resource_holds_on_that_resource_only(): void
    {
        $this->accessKnows('anna', 'active', [['role' => self::ROLE, 'resource' => ['kind' => 'item', 'id' => '9']]], ['demo.view']);

        self::assertSame(200, $this->get('/items/9', 'anna')->getStatusCode());
        self::assertSame(403, $this->get('/items/8', 'anna')->getStatusCode(), 'another resource');
        self::assertSame(403, $this->get('/items', 'anna')->getStatusCode(), 'without a resource only a grant everywhere counts');
    }

    #[Test]
    public function a_request_without_a_valid_token_is_unauthenticated(): void
    {
        $missing = $this->kernel->handle(Request::create(DemoController::PREFIX . '/items'));
        $forged = $this->kernel->handle(Request::create(DemoController::PREFIX . '/items', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . new TestIssuer(new NativeClock())->forgedAccessToken('anna', SecurityKernel::AUDIENCE)]));

        self::assertSame(401, $missing->getStatusCode());
        self::assertSame('Bearer', $missing->headers->get('WWW-Authenticate'));
        self::assertSame('application/problem+json', $missing->headers->get('Content-Type'));
        self::assertSame(401, $forged->getStatusCode());
        self::assertSame('Bearer error="invalid_token"', $forged->headers->get('WWW-Authenticate'));
        self::assertSame('application/problem+json', $forged->headers->get('Content-Type'));
    }

    /** Whatever the order Access's events arrive in, the projection ends as Access's state. */
    #[Test]
    public function events_arriving_out_of_order_leave_access_s_state(): void
    {
        $account = AccountIdentity::of(TestIssuer::DEFAULT_ISSUER, 'anna');
        $grant = ['role' => self::ROLE, 'resource' => null];
        $this->publish(AccessEvents::ACCOUNT_LINKED_TO_PARTY, ['id' => $account, 'version' => 6, 'party' => '4b9c3c1e-3f5e-4a43-9c55-1b1f3c0d2a10']);
        $this->publish(AccessEvents::ROLE_REVOKED, ['id' => $account, 'version' => 4, ...$grant]);
        $this->publish(AccessEvents::ROLE_GRANTED, ['id' => $account, 'version' => 3, ...$grant]);
        $this->publish(AccessEvents::ACCOUNT_SUSPENDED, ['id' => $account, 'version' => 5]);
        $this->publish(AccessEvents::ACCOUNT_REGISTERED, ['id' => $account, 'version' => 1, 'kind' => 'person', 'issuer' => TestIssuer::DEFAULT_ISSUER, 'subject' => 'anna', 'status' => 'active', 'party' => null]);
        $this->publish(AccessEvents::ROLE_REMOVED, ['id' => self::ROLE, 'version' => 3]);
        $this->publish(AccessEvents::ROLE_PERMISSIONS_CHANGED, ['id' => self::ROLE, 'version' => 2, 'permissions' => ['demo.view']]);
        $this->publish(AccessEvents::ROLE_DEFINED, ['id' => self::ROLE, 'version' => 1, 'permissions' => ['demo.change']]);
        $this->project(1);
        $users = $this->service(Users::class);
        \assert($users instanceof Users);
        $caller = $users->loadUserByIdentifier('anna', ['iss' => TestIssuer::DEFAULT_ISSUER]);
        \assert($caller instanceof Caller);
        self::assertFalse($caller->known, 'linked to a party, but its registration not projected yet');
        self::assertSame(ApiFirewall::ACCOUNT_NOT_KNOWN, json_decode((string) $this->get('/items', 'anna')->getContent(), true)['type'] ?? null);
        $this->project(7);

        self::assertSame(['status' => 'suspended', 'party_id' => '4b9c3c1e-3f5e-4a43-9c55-1b1f3c0d2a10'], $this->connection()->fetchAssociative('SELECT status, party_id FROM ' . AccessEvents::ACCOUNTS));
        self::assertSame([false], array_map(boolval(...), $this->connection()->fetchFirstColumn('SELECT held FROM ' . AccessEvents::GRANTS)));
        self::assertSame(['[]'], $this->connection()->fetchFirstColumn('SELECT permissions::text FROM ' . AccessEvents::ROLES), 'the removal stands: an older change of the permissions is ignored');
    }

    /** An account activated, its role defined anew, a grant again: later events change what earlier ones set. */
    #[Test]
    public function later_events_change_what_earlier_ones_set(): void
    {
        $this->accessKnows('anna', 'awaiting_activation', [['role' => self::ROLE, 'resource' => null]], ['demo.change']);
        $this->accessKnows('bob', 'awaiting_activation', [['role' => self::OTHER_ROLE, 'resource' => null]], ['demo.view']);
        self::assertSame(403, $this->get('/items', 'anna')->getStatusCode());
        self::assertSame(403, $this->get('/items', 'bob')->getStatusCode(), 'an account awaiting activation holds nothing');

        $account = AccountIdentity::of(TestIssuer::DEFAULT_ISSUER, 'anna');
        $this->publish(AccessEvents::ACCOUNT_ACTIVATED, ['id' => $account, 'version' => 10]);
        $this->publish(AccessEvents::ROLE_PERMISSIONS_CHANGED, ['id' => self::ROLE, 'version' => 10, 'permissions' => ['demo.change', 'demo.view']]);
        $this->project(2);

        self::assertSame(200, $this->get('/items', 'anna')->getStatusCode());
    }

    /**
     * A step of the deploy: the kernel's modules' catalogues go to the outbox, which forwards each to Access once Access
     * can be reached; deployed before Access (nothing bound for it yet), the module's deploy neither fails nor loses
     * the catalogue (ADR 0017).
     */
    #[Test]
    public function the_catalogues_reach_access_deployed_later(): void
    {
        $broker = $this->service(AmqpConnectionFactory::class);
        \assert($broker instanceof AmqpConnectionFactory);
        $context = $broker->createContext();
        $access = $context->createQueue('distributed_' . SecurityKernel::ACCESS_ADDRESS);
        $context->deleteQueue($access);
        $application = new Application($this->kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        self::assertSame(0, $application->run(new ArrayInput(['command' => 'archim:security:publish-catalogues']), $output), 'the deploy step needs no Access');
        self::assertSame("The catalogue of demo is in the outbox, forwarded to Access by ecotone:run security.catalogues.\n", $output->fetch());
        $this->forwardCatalogues();
        self::assertSame(1, (int) $this->connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]), 'kept in the outbox while Access cannot be reached');
        $retryIn = (int) $this->connection()->fetchOne('SELECT delayed_until - extract(epoch FROM clock_timestamp())::bigint FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]);
        self::assertGreaterThan(25, $retryIn, 'in seconds: ' . $retryIn . '; ' . 'retried as a forwarding channel: every 30 seconds, never dead-lettered');

        $exchange = $context->createTopic(AmqpDistributionModule::AMQP_DISTRIBUTED_EXCHANGE);
        $exchange->setType(AmqpTopic::TYPE_TOPIC);
        $exchange->addFlag(AmqpTopic::FLAG_DURABLE);
        $context->declareTopic($exchange);
        $access->addFlag(AmqpQueue::FLAG_DURABLE);
        $context->declareQueue($access);
        $context->bind(new AmqpBind($exchange, $access, SecurityKernel::ACCESS_ADDRESS));
        // the retry, due in 30 seconds, made due now
        $this->connection()->executeStatement('UPDATE enqueue SET delayed_until = NULL WHERE queue = ?', [SecurityContext::CATALOGUES]);
        $this->forwardCatalogues();

        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]), 'forwarded');
        $sent = $context->createConsumer($access)->receive(5000);
        self::assertNotNull($sent, 'Access received the catalogue');
        $payload = json_decode($sent->getBody(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        JsonSchemaContract::assertMatches(__DIR__ . '/../../access-contract/schema/distributed/access.replace_permission_catalogue.json', $payload);
        self::assertSame('demo', $payload['module']);
        self::assertContains(CatalogueSender::REPLACE_PERMISSION_CATALOGUE, $sent->getHeaders() + $sent->getProperties(), 'routed to Access\'s command');
        self::assertNull($context->createConsumer($access)->receiveNoWait(), 'one catalogue, one command');
        $context->close();
    }

    /** Every example of Access's public events, as its contract gives them, is projected. */
    #[Test]
    public function the_examples_of_access_s_contract_are_projected(): void
    {
        $count = 0;
        foreach (glob(AccessEventsContractTest::PUBLIC_EVENTS . 'public.access.*.json') ?: [] as $schema) {
            foreach (JsonSchemaContract::examples($schema) as $example) {
                $this->publish(basename($schema, '.json'), $example);
                ++$count;
            }
        }
        $this->project($count);

        self::assertGreaterThanOrEqual(9, $count);
        self::assertGreaterThan(0, (int) $this->connection()->fetchOne('SELECT count(*) FROM ' . AccessEvents::ACCOUNTS));
        self::assertGreaterThan(0, (int) $this->connection()->fetchOne('SELECT count(*) FROM ' . AccessEvents::GRANTS));
        self::assertGreaterThan(0, (int) $this->connection()->fetchOne('SELECT count(*) FROM ' . AccessEvents::ROLES));
    }

    #[Test]
    public function a_caller_is_found_by_its_issuer_and_refreshed(): void
    {
        $this->accessKnows('anna', 'active', [['role' => self::ROLE, 'resource' => ['kind' => 'item', 'id' => '7']]], ['demo.view', 'demo.change']);
        $users = $this->service(Users::class);
        \assert($users instanceof Users);

        $caller = $users->loadUserByIdentifier('anna', ['iss' => TestIssuer::DEFAULT_ISSUER]);
        self::assertInstanceOf(Caller::class, $caller);
        self::assertEquals([new HeldPermission('demo.change', 'item', '7'), new HeldPermission('demo.view', 'item', '7')], $caller->permissions);
        self::assertTrue($caller->active);
        self::assertTrue($caller->known);
        self::assertFalse($users->loadUserByIdentifier('nobody', ['iss' => TestIssuer::DEFAULT_ISSUER])->known);
        self::assertEquals($caller, $users->refreshUser($caller));
        self::assertTrue($users->supportsClass(Caller::class));
        self::assertFalse($users->supportsClass(InMemoryUser::class));

        foreach ([[], ['iss' => ''], ['iss' => 7]] as $claims) {
            try {
                $users->loadUserByIdentifier('anna', $claims);
                self::fail('A caller without an issuer');
            } catch (UserNotFoundException) {
            }
        }
        $this->expectException(UnsupportedUserException::class);
        $users->refreshUser(new InMemoryUser('anna', null));
    }

    /** What a role no longer defined, or a grant no longer held, gave is no longer held. */
    #[Test]
    public function a_role_removed_or_a_grant_revoked_gives_nothing(): void
    {
        $this->accessKnows('anna', 'active', [['role' => self::ROLE, 'resource' => null]], ['demo.view']);
        $this->accessKnows('bob', 'active', [['role' => self::OTHER_ROLE, 'resource' => null]], ['demo.view']);
        $this->publish(AccessEvents::ROLE_REVOKED, ['id' => AccountIdentity::of(TestIssuer::DEFAULT_ISSUER, 'anna'), 'version' => 10, 'role' => self::ROLE, 'resource' => null]);
        $this->project(1);

        self::assertSame(403, $this->get('/items', 'anna')->getStatusCode(), 'revoked');
        self::assertSame(200, $this->get('/items', 'bob')->getStatusCode(), 'still granted');

        $this->publish(AccessEvents::ROLE_REMOVED, ['id' => self::OTHER_ROLE, 'version' => 10]);
        $this->project(1);

        self::assertSame(403, $this->get('/items', 'bob')->getStatusCode(), 'its role removed');
    }

    /**
     * @param list<array{role: string, resource: array{kind: string, id: string}|null}> $grants
     * @param list<string> $permissions of each role of the grants
     */
    private function accessKnows(string $subject, string $status, array $grants, array $permissions, ?string $party = null): void
    {
        $account = AccountIdentity::of(TestIssuer::DEFAULT_ISSUER, $subject);
        $this->publish(AccessEvents::ACCOUNT_REGISTERED, ['id' => $account, 'version' => 1, 'kind' => 'person', 'issuer' => TestIssuer::DEFAULT_ISSUER, 'subject' => $subject, 'status' => $status, 'party' => $party]);
        $roles = array_values(array_unique(array_column($grants, 'role')));
        foreach ($roles as $role) {
            $this->publish(AccessEvents::ROLE_DEFINED, ['id' => $role, 'version' => 1, 'permissions' => $permissions]);
        }
        foreach ($grants as $i => $grant) {
            $this->publish(AccessEvents::ROLE_GRANTED, ['id' => $account, 'version' => 2 + $i, ...$grant]);
        }
        $this->project(1 + \count($roles) + \count($grants));
    }

    /** @param array<string, mixed> $payload */
    private function publish(string $name, array $payload): void
    {
        $eventBus = $this->service(EventBus::class);
        \assert($eventBus instanceof EventBus);
        $eventBus->publishWithRouting($name, $payload, MediaType::APPLICATION_X_PHP, [MessageHeaders::PUBLIC_EVENT_ID => Uuid::uuid4()->toString()]);
        ++$this->version;
    }

    private function project(int $messages): void
    {
        $messaging = $this->service(ConfiguredMessagingSystem::class);
        \assert($messaging instanceof ConfiguredMessagingSystem);
        $messaging->run(SecurityContext::ACCESS_EVENTS, ExecutionPollingMetadata::createWithTestingSetup(amountOfMessagesToHandle: $messages, maxExecutionTimeInMilliseconds: 10000, failAtError: true));
    }

    private function forwardCatalogues(): void
    {
        $messaging = $this->service(ConfiguredMessagingSystem::class);
        \assert($messaging instanceof ConfiguredMessagingSystem);
        $messaging->run(SecurityContext::CATALOGUES, ExecutionPollingMetadata::createWithTestingSetup(amountOfMessagesToHandle: 1, maxExecutionTimeInMilliseconds: 3000, failAtError: false));
    }

    private function get(string $path, string $subject): Response
    {
        $token = new TestIssuer(new NativeClock())->accessToken($subject, SecurityKernel::AUDIENCE);

        return $this->kernel->handle(Request::create(DemoController::PREFIX . $path, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]));
    }

    private function service(string $id): object
    {
        $service = $this->kernel->getContainer()->get('test.service_container')->get($id);
        \assert(\is_object($service));

        return $service;
    }

    private function connection(): Connection
    {
        $connection = $this->service('doctrine.dbal.default_connection');
        \assert($connection instanceof Connection);

        return $connection;
    }

    /** @param array<string, mixed> $input */
    private function console(array $input): void
    {
        $application = new Application($this->kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        self::assertSame(0, $application->run(new ArrayInput($input), $output), $output->fetch());
    }

    private static function createDatabase(): void
    {
        $server = DriverManager::getConnection(['dbname' => 'postgres'] + new DsnParser(['pgsql' => 'pdo_pgsql'])->parse(SecurityKernel::databaseDsn()));
        if ($server->fetchOne('SELECT 1 FROM pg_database WHERE datname = ?', [SecurityKernel::DATABASE]) === false) {
            $server->executeStatement('CREATE DATABASE ' . SecurityKernel::DATABASE);
        }
        $server->close();
    }
}
