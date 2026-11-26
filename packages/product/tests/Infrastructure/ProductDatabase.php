<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure;

use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use ByDomain\ArchIM\Messaging\Outbox\PublicEventOutbox;
use ByDomain\ArchIM\Product\Fixtures\RecordingDistributedBus;
use ByDomain\ArchIM\Product\Infrastructure\Config\ProductConfig;
use ByDomain\ArchIM\Product\Infrastructure\Converter\DefinitionEventConverters;
use ByDomain\ArchIM\Product\Infrastructure\Converter\ProductIdentifierConverter;
use ByDomain\ArchIM\Product\Infrastructure\Converter\ProductRelationshipEventConverters;
use ByDomain\ArchIM\Product\Infrastructure\Converter\ProductRelationshipIdConverter;
use ByDomain\ArchIM\Product\Infrastructure\PublicEvent\ProductPublicEventTranslator;
use ByDomain\ArchIM\Product\Infrastructure\ReadModel\DbalProductGraph;
use ByDomain\ArchIM\Product\Infrastructure\ReadModel\DbalProductQueries;
use ByDomain\ArchIM\Product\Infrastructure\ReadModel\DefinitionVersionsProjection;
use ByDomain\ArchIM\Product\Infrastructure\ReadModel\ProductRelationshipsProjection;
use ByDomain\ArchIM\Product\ProductDefinition;
use ByDomain\ArchIM\Product\ProductRelationship;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipGateway;
use ByDomain\ArchIM\Product\ReadModel\ProductQueriesGateway;
use ByDomain\ArchIM\Product\Relationship\Policy\ProductRelationshipDefiningPolicy;
use ByDomain\ArchIM\Product\Relationship\Policy\ProductRelationshipPolicies;
use ByDomain\ArchIM\Product\Relationship\ProductGraph;
use ByDomain\ArchIM\Product\Relationship\RelationshipsOfWithdrawnDefinitions;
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
 * Product as it runs in its deployment, for the integration tests: the definition and relationship streams in the PDO
 * event store, the synchronous read models (read by the relationship policies through `DbalProductGraph`) and the
 * public event outbox and the `product.housekeeping` DBAL channel, all on one connection. The Distributed Bus the
 * outbox forwards to is recorded.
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

    public static function bootstrap(RecordingDistributedBus $distributedBus = new RecordingDistributedBus(), ?object $extraService = null): FlowTestSupport
    {
        $connectionFactory = DbalConnection::fromDsn(self::databaseDsn());
        self::migrate();
        $services = [
            new DefinitionEventConverters(),
            new ProductRelationshipEventConverters(),
            new ProductIdentifierConverter(),
            new ProductRelationshipIdConverter(),
            new ProductPublicEventTranslator(),
            new DefinitionVersionsProjection($connectionFactory),
            new ProductRelationshipsProjection($connectionFactory),
            new DbalProductQueries($connectionFactory),
            new RelationshipsOfWithdrawnDefinitions(),
            new PublicEventOutbox(),
        ];
        if ($extraService !== null) {
            $services[] = $extraService;
        }

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [ProductDefinition::class, ProductDefinitionGateway::class, ProductRelationship::class, ProductRelationshipGateway::class, ProductQueriesGateway::class, ...array_map(get_class(...), $services)],
            containerOrAvailableServices: [
                ...$services,
                ProductGraph::class => new DbalProductGraph($connectionFactory),
                ProductRelationshipDefiningPolicy::class => ProductRelationshipPolicies::defaults(),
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
                    ...ProductConfig::extensionObjects(),
                ]),
            addInMemoryStateStoredRepository: false,
            addInMemoryEventSourcedRepository: false,
        );
    }

    /** What the module's migration will do: the read models the relationship policies read exist before the first command. */
    public static function migrate(): void
    {
        foreach ([...DefinitionVersionsProjection::schemaSql(), ...ProductRelationshipsProjection::schemaSql()] as $statement) {
            self::connection()->executeStatement($statement);
        }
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

    /** Messages waiting on `product.housekeeping` (0 before the table exists). */
    public static function housekeepingMessages(): int
    {
        try {
            return (int) self::connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [ProductConfig::HOUSEKEEPING]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            return 0;
        }
    }

    public static function clearHousekeeping(): void
    {
        try {
            self::connection()->executeStatement('DELETE FROM enqueue WHERE queue = ?', [ProductConfig::HOUSEKEEPING]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
        }
    }

    public static function connection(): Connection
    {
        return DbalConnection::fromDsn(self::databaseDsn())->createContext()->getDbalConnection();
    }
}
