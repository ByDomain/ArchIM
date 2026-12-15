<?php

declare(strict_types=1);

namespace ArchIM\MonolithExample;

use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Messaging\ModuleAddresses;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Party\Infrastructure\Config\PartyConfig;
use ArchIM\Party\PublishedLanguage\Distributed\PartyCommands;
use ArchIM\ProductAttribution\Infrastructure\Config\ProductAttributionConfig;
use ArchIM\Testing\Behat\Assert;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Hook\BeforeScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Ecotone\Amqp\Distribution\AmqpDistributionModule;
use Ecotone\Messaging\Config\ConfiguredMessagingSystem;
use Ecotone\Messaging\Conversion\MediaType;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Modelling\DistributedBus;
use Enqueue\AmqpExt\AmqpConnectionFactory;
use Interop\Amqp\AmqpQueue;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * The monolith used as an installation uses it: the modules' HTTP APIs, a command another deployment sends Party over
 * the Distributed Bus, and the kernel's processes, run here one after another until nothing waits. Every scenario
 * starts on an empty database and an empty queue of the kernel's Distributed Bus consumer, as the administrator of the
 * four modules.
 */
final class MonolithContext implements Context
{
    /** The kernel's processes, in the order a message passes them: outbox to broker, broker to the modules' channels. */
    private const array CONSUMERS = [
        OutboxConfig::CHANNEL,
        OutboxConfig::REPUBLICATION,
        MonolithKernel::SERVICE_NAME,
        ProductAttributionConfig::PARTY_EVENTS,
        ProductAttributionConfig::PRODUCT_EVENTS,
        CrmConfig::PARTY_EVENTS,
        CrmConfig::PARTY_COMMANDS,
        // Party's answers to CRM's commands: its outbox, then the broker's channel sending them to their replyTo
        self::PARTY_REPLIES_OUTBOX,
        PartyConfig::REPLIES,
    ];

    /** `OutboxConfig::durableChannelName(PartyConfig::REPLIES)`, which a constant cannot call. */
    private const string PARTY_REPLIES_OUTBOX = PartyConfig::REPLIES . '_dbal';

    /** The queue the broker keeps for the kernel's Distributed Bus consumer. */
    private const string QUEUE = AmqpDistributionModule::CHANNEL_PREFIX . MonolithKernel::SERVICE_NAME;

    private const int RUN_MILLISECONDS = 500;

    /** Far more runs than a scenario needs: messages that never stop waiting fail a scenario, not lengthen it. */
    private const int MAX_RUNS = 10;

    private static bool $databaseExists = false;

    private ?Response $response = null;

    public function __construct(
        private readonly KernelInterface $kernel,
        private readonly Connection $connection,
    ) {}

    #[BeforeScenario]
    public function emptyDatabaseAndQueue(): void
    {
        $this->createDatabase();
        $this->connection->executeStatement('DROP SCHEMA public CASCADE');
        $this->connection->executeStatement('CREATE SCHEMA public');
        $this->console(['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $this->console(['command' => 'ecotone:migration:database:setup', '--initialize' => true]);
        // the consumer declares its queue and binds it on its first run
        $this->purgeQueue();
        $this->run(MonolithKernel::SERVICE_NAME);
        AccessKnows::administrator($this->kernel);
    }

    /** A command such as CRM sends Party, addressed as the kernel's configuration says Party is reached. */
    #[When('another deployment asks Party over the Distributed Bus to register the organization :partyId named :name')]
    public function partyIsAskedToRegister(string $partyId, string $name): void
    {
        $addresses = $this->container()->get(ModuleAddresses::class);
        \assert($addresses instanceof ModuleAddresses);
        $distributedBus = $this->container()->get(DistributedBus::class);
        \assert($distributedBus instanceof DistributedBus);
        $distributedBus->sendCommand(
            $addresses->of(PartyCommands::SERVICE),
            PartyCommands::REGISTER_ORGANIZATION,
            json_encode(['partyId' => $partyId, 'name' => $name, 'registeredAt' => FixedClock::NOW], \JSON_THROW_ON_ERROR),
            MediaType::APPLICATION_JSON,
        );
    }

    #[When('the kernel\'s processes have run')]
    public function processesHaveRun(): void
    {
        // a message passes several processes: a command, its public event to the broker, back to a module's channel
        for ($pass = 0; $pass < self::MAX_RUNS; ++$pass) {
            foreach (self::CONSUMERS as $consumer) {
                $this->run($consumer);
            }
            if ($this->nothingWaits()) {
                return;
            }
        }

        throw new \RuntimeException(\sprintf('Messages still wait after %d passes of the kernel\'s processes', self::MAX_RUNS));
    }

    /** Party's and Product's public events left for the broker while no Product attribution listened, and were lost. */
    #[Given('the public events so far reached the broker before Product attribution was deployed')]
    public function lostBeforeProductAttribution(): void
    {
        for ($run = 0; $this->waitingIn([OutboxConfig::CHANNEL]) > 0; ++$run) {
            Assert::assertLessThan(self::MAX_RUNS, $run, 'The outbox still holds public events');
            $this->run(OutboxConfig::CHANNEL);
        }
        $this->purgeQueue();
    }

    /** The post-deploy step of a consumer deployed later (ADR 0010), on the kernel holding the owners' histories. */
    #[When('the history of these public events is re-published to :consumer:')]
    public function republished(string $consumer, PyStringNode $publicNames): void
    {
        $this->console(['command' => 'archim:republish', 'consumer' => $consumer, 'public-names' => array_values(array_filter(array_map(trim(...), $publicNames->getStrings())))]);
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

    #[Then('the response is a :status :type problem saying :detail')]
    public function theResponseIsAProblem(int $status, string $type, string $detail): void
    {
        $this->theStatusIs($status);
        Assert::assertSame('application/problem+json', $this->response()->headers->get('Content-Type'));
        Assert::assertSame(['https://archim.bydomain/problem/' . $type, $detail], [$this->body()['type'] ?? null, $this->body()['detail'] ?? null]);
    }

    /** A field of the body, by its path (`names.0.name`). */
    #[Then('the response field :path is the text :text')]
    public function theFieldIsTheText(string $path, string $text): void
    {
        $field = $this->body();
        foreach (explode('.', $path) as $key) {
            Assert::assertIsArray($field, $path);
            Assert::assertArrayHasKey($key, $field, \sprintf('%s in %s', $path, (string) $this->response()->getContent()));
            $field = $field[$key];
        }
        Assert::assertSame($text, $field, $path);
    }

    #[Then('the response field :path is null')]
    public function theFieldIsNull(string $path): void
    {
        $field = $this->body();
        foreach (explode('.', $path) as $key) {
            Assert::assertIsArray($field, $path);
            Assert::assertArrayHasKey($key, $field, \sprintf('%s in %s', $path, (string) $this->response()->getContent()));
            $field = $field[$key];
        }
        Assert::assertSame(null, $field, $path);
    }

    /** As the administrator, with a token for the audience of the API the path is in. */
    private function send(string $method, string $path, ?string $body = null): void
    {
        $audience = null;
        foreach (MonolithKernel::AUDIENCES as $prefix => $candidate) {
            if (str_starts_with($path, $prefix . '/')) {
                $audience = $candidate;
            }
        }
        Assert::assertNotNull($audience, \sprintf('%s is in no module\'s API', $path));
        $this->response = $this->kernel->handle(Request::create($path, $method, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => AccessKnows::bearer($audience),
        ], content: $body));
    }

    /**
     * One run of a process, of half a second: the kernel's Distributed Bus consumer waits on the broker, and a
     * database channel polls its table, for as long as a run lasts.
     */
    private function run(string $consumer): void
    {
        $clock = $this->container()->get(ClockInterface::class);
        \assert($clock instanceof FixedClock);
        $messaging = $this->container()->get(ConfiguredMessagingSystem::class);
        \assert($messaging instanceof ConfiguredMessagingSystem);
        $clock->whileProcessesRun(static fn() => $messaging->run($consumer, ExecutionPollingMetadata::createWithDefaults()->withExecutionTimeLimitInMilliseconds(self::RUN_MILLISECONDS)->withStopOnError(true)));
    }

    private function nothingWaits(): bool
    {
        return $this->waitingIn(array_values(array_diff(self::CONSUMERS, [MonolithKernel::SERVICE_NAME]))) === 0 && $this->waiting() === 0;
    }

    /** @param list<string> $channels the kernel's database channels */
    private function waitingIn(array $channels): int
    {
        return (int) $this->connection->fetchOne('SELECT count(*) FROM enqueue WHERE queue IN (?)', [$channels], [ArrayParameterType::STRING]);
    }

    /** The messages ready in the kernel's queue, or null if the broker has no such queue yet: a passive declaration. */
    private function waiting(): ?int
    {
        $connectionFactory = $this->container()->get(AmqpConnectionFactory::class);
        \assert($connectionFactory instanceof AmqpConnectionFactory);
        $context = $connectionFactory->createContext();
        try {
            $queue = $context->createQueue(self::QUEUE);
            $queue->addFlag(AmqpQueue::FLAG_PASSIVE);

            return $context->declareQueue($queue);
        } catch (\AMQPQueueException) {
            return null;
        } finally {
            $context->close();
        }
    }

    /** What an earlier run left in the kernel's queue goes, unhandled. */
    private function purgeQueue(): void
    {
        if ($this->waiting() === null) {
            return;
        }
        $connectionFactory = $this->container()->get(AmqpConnectionFactory::class);
        \assert($connectionFactory instanceof AmqpConnectionFactory);
        $context = $connectionFactory->createContext();
        $context->purgeQueue($context->createQueue(self::QUEUE));
        $context->close();
    }

    private function container(): ContainerInterface
    {
        $container = $this->kernel->getContainer()->get('test.service_container');
        \assert($container instanceof ContainerInterface);

        return $container;
    }

    private function response(): Response
    {
        return $this->response ?? throw new \LogicException('No request was sent');
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        $decoded = json_decode((string) $this->response()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        Assert::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function createDatabase(): void
    {
        if (self::$databaseExists) {
            return;
        }
        $params = $this->connection->getParams();
        $server = DriverManager::getConnection(['dbname' => 'postgres'] + $params);
        $database = (string) ($params['dbname'] ?? MonolithKernel::DATABASE);
        if ($server->fetchOne('SELECT 1 FROM pg_database WHERE datname = ?', [$database]) === false) {
            $server->executeStatement('CREATE DATABASE "' . str_replace('"', '""', $database) . '"');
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
