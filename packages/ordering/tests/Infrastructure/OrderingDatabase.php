<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Infrastructure;

use ByDomain\ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use ByDomain\ArchIM\Messaging\Outbox\PublicEventOutbox;
use ByDomain\ArchIM\Ordering\Fixture\RecordingDistributedBus;
use ByDomain\ArchIM\Ordering\Fulfillment\OrderServicesLocator;
use ByDomain\ArchIM\Ordering\Infrastructure\Config\OrderingConfig;
use ByDomain\ArchIM\Ordering\Infrastructure\Converter\OrderEventConverters;
use ByDomain\ArchIM\Ordering\Infrastructure\Converter\OrderIdConverter;
use ByDomain\ArchIM\Ordering\Infrastructure\Converter\OrderReachedFinalStateConverter;
use ByDomain\ArchIM\Ordering\Infrastructure\Distributed\FulfillmentStateReceiver;
use ByDomain\ArchIM\Ordering\Infrastructure\PublicEvent\OrderingPublicEventTranslator;
use ByDomain\ArchIM\Ordering\Infrastructure\ReadModel\DbalOrderQueries;
use ByDomain\ArchIM\Ordering\Infrastructure\ReadModel\OrdersProjection;
use ByDomain\ArchIM\Ordering\Order;
use ByDomain\ArchIM\Ordering\OrderFinishedReplier;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderGateway;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderQueriesGateway;
use ByDomain\ArchIM\Ordering\RoleValidation\RoleValidationPolicyLocator;
use Doctrine\DBAL\Connection;
use Ecotone\Amqp\Distribution\AmqpDistributedBusConfiguration;
use Ecotone\Dbal\Configuration\DbalConfiguration;
use Ecotone\Dbal\DbalConnection;
use Ecotone\EventSourcing\EventSourcingConfiguration;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Enqueue\AmqpExt\AmqpConnectionFactory;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\TestCase;

/**
 * Ordering as it runs in its deployment, for the integration tests: the order stream in the PDO event store, the
 * synchronous `OrdersProjection`, the public event outbox and the durable reply channel, all on one connection.
 * With an AMQP DSN it also joins the Distributed Bus as the `ordering` service; without it, the bus is recorded.
 */
final class OrderingDatabase
{
    private static ?DbalConnectionFactory $previous = null;

    public static function databaseDsn(): string
    {
        return getenv('DATABASE_DSN') ?: 'pgsql://archim:archim@localhost:55432/archim_test';
    }

    public static function amqpDsn(): string
    {
        return getenv('AMQP_DSN') ?: 'amqp://archim:archim@localhost:55672/%2f';
    }

    /** Skips the test locally (fails it in CI) when PostgreSQL is not reachable. */
    public static function requireDatabase(TestCase $test): void
    {
        try {
            self::connection()->executeQuery('SELECT 1');
        } catch (\Throwable $exception) {
            if (getenv('CI') !== false) {
                TestCase::fail('PostgreSQL is not available in CI: ' . $exception->getMessage());
            }
            TestCase::markTestSkipped('PostgreSQL is not available: ' . $exception->getMessage());
        }
    }

    public static function bootstrap(?object $extraService = null, bool $distributed = false, RecordingDistributedBus $recordedBus = new RecordingDistributedBus()): FlowTestSupport
    {
        // PHPUnit keeps every test, and the Ecotone it holds, until the run ends: the previous test's connection is
        // closed here, or the integration suite runs out of PostgreSQL's connections
        self::$previous?->createContext()->getDbalConnection()->close();
        $connectionFactory = self::$previous = new DbalConnectionFactory(self::databaseDsn());
        $services = [
            new OrderEventConverters(),
            new OrderReachedFinalStateConverter(),
            new OrderIdConverter(),
            new JsonArrayConverter(),
            new OrdersProjection($connectionFactory),
            new DbalOrderQueries($connectionFactory),
            new OrderFinishedReplier(),
            new OrderingPublicEventTranslator(),
            new OrderingConfig(),
            new PublicEventOutbox(),
            new FulfillmentStateReceiver(),
            OrderServicesLocator::class => new OrderServicesLocator(),
            RoleValidationPolicyLocator::class => new RoleValidationPolicyLocator(),
            DbalConnectionFactory::class => $connectionFactory,
        ];
        $classes = array_map(static fn(object $service): string => $service::class, array_filter($services, static fn($key) => \is_int($key), \ARRAY_FILTER_USE_KEY));
        $classes = [...$classes, Order::class, OrderGateway::class, OrderQueriesGateway::class];
        if ($extraService !== null) {
            $services[] = $extraService;
            $classes[] = $extraService::class;
        }

        $packages = [ModulePackageList::DBAL_PACKAGE, ModulePackageList::EVENT_SOURCING_PACKAGE, ModulePackageList::ASYNCHRONOUS_PACKAGE];
        $extensions = [
            DbalConfiguration::createWithDefaults()->withTransactionOnCommandBus(true),
            EventSourcingConfiguration::createWithDefaults(),
            ...OutboxConfig::extensionObjects(),
            ...OutboxConfig::durable(OrderingConfig::ASYNC_CHANNEL),
        ];
        if ($distributed) {
            $packages[] = ModulePackageList::AMQP_PACKAGE;
            $services[AmqpConnectionFactory::class] = new AmqpConnectionFactory(['dsn' => self::amqpDsn()]);
            $extensions[] = AmqpDistributedBusConfiguration::createPublisher();
            $extensions[] = AmqpDistributedBusConfiguration::createConsumer();
        } else {
            $services[\Ecotone\Modelling\DistributedBus::class] = $recordedBus;
        }

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: $classes,
            containerOrAvailableServices: $services,
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withServiceName(OrderingConfig::SERVICE_NAME)
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept($packages))
                ->withExtensionObjects($extensions),
            addInMemoryStateStoredRepository: false,
            addInMemoryEventSourcedRepository: false,
        );
    }

    /** Rows a queue of the shared test database holds (0 before the table exists). */
    public static function outboxRows(string $queue): int
    {
        try {
            return (int) self::connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [$queue]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            return 0;
        }
    }

    public static function clearOutboxes(): void
    {
        try {
            self::connection()->executeStatement('DELETE FROM enqueue WHERE queue IN (?, ?)', [OutboxConfig::CHANNEL, OutboxConfig::durableChannelName(OrderingConfig::ASYNC_CHANNEL)]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
        }
    }

    /** Events of the order in the event store. */
    public static function eventsOf(string $orderId): int
    {
        $table = self::connection()->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [Order::STREAM]);

        return $table === false ? 0 : (int) self::connection()->fetchOne(\sprintf('SELECT count(*) FROM %s WHERE metadata->>\'_aggregate_id\' = ?', $table), [$orderId]);
    }

    public static function connection(): Connection
    {
        return DbalConnection::fromDsn(self::databaseDsn())->createContext()->getDbalConnection();
    }
}
