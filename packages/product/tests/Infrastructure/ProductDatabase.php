<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure;

use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use ByDomain\ArchIM\Messaging\Outbox\PublicEventOutbox;
use ByDomain\ArchIM\Product\Fixtures\RecordingDistributedBus;
use ByDomain\ArchIM\Product\Infrastructure\Converter\DefinitionEventConverters;
use ByDomain\ArchIM\Product\Infrastructure\Converter\ProductIdentifierConverter;
use ByDomain\ArchIM\Product\Infrastructure\PublicEvent\ProductPublicEventTranslator;
use ByDomain\ArchIM\Product\Infrastructure\ReadModel\DbalProductQueries;
use ByDomain\ArchIM\Product\Infrastructure\ReadModel\DefinitionVersionsProjection;
use ByDomain\ArchIM\Product\ProductDefinition;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use ByDomain\ArchIM\Product\ReadModel\ProductQueriesGateway;
use Doctrine\DBAL\Connection;
use Ecotone\Dbal\Configuration\DbalConfiguration;
use Ecotone\Dbal\DbalConnection;
use Ecotone\EventSourcing\EventSourcingConfiguration;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Ecotone\Modelling\DistributedBus;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\TestCase;

/**
 * Product as it runs in its deployment, for the integration tests: the definition stream in the PDO event store, the
 * synchronous read model and the public event outbox, all on one connection. The Distributed Bus the outbox forwards
 * to is recorded.
 */
final class ProductDatabase
{
    public static function databaseDsn(): string
    {
        return getenv('DATABASE_DSN') ?: 'pgsql://archim:archim@localhost:55432/archim_test';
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

    public static function bootstrap(RecordingDistributedBus $distributedBus = new RecordingDistributedBus()): FlowTestSupport
    {
        $connectionFactory = DbalConnection::fromDsn(self::databaseDsn());
        $services = [
            new DefinitionEventConverters(),
            new ProductIdentifierConverter(),
            new ProductPublicEventTranslator(),
            new DefinitionVersionsProjection($connectionFactory),
            new DbalProductQueries($connectionFactory),
            new PublicEventOutbox(),
        ];

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [ProductDefinition::class, ProductDefinitionGateway::class, ProductQueriesGateway::class, ...array_map(get_class(...), $services)],
            containerOrAvailableServices: [
                ...$services,
                DbalConnectionFactory::class => $connectionFactory,
                DistributedBus::class => $distributedBus,
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withServiceName('product')
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::DBAL_PACKAGE, ModulePackageList::EVENT_SOURCING_PACKAGE, ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects([
                    DbalConfiguration::createWithDefaults()->withTransactionOnCommandBus(true),
                    EventSourcingConfiguration::createWithDefaults(),
                    ...OutboxConfig::extensionObjects(),
                ]),
            addInMemoryStateStoredRepository: false,
            addInMemoryEventSourcedRepository: false,
        );
    }

    public static function clearOutbox(): void
    {
        try {
            self::connection()->executeStatement('DELETE FROM enqueue WHERE queue = ?', [OutboxConfig::CHANNEL]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
        }
    }

    public static function outboxRows(): int
    {
        try {
            return (int) self::connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [OutboxConfig::CHANNEL]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            return 0;
        }
    }

    public static function connection(): Connection
    {
        return DbalConnection::fromDsn(self::databaseDsn())->createContext()->getDbalConnection();
    }
}
