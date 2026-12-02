<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\Infrastructure;

use ByDomain\ArchIM\Catalog\CatalogEntry;
use ByDomain\ArchIM\Catalog\Category\Categories;
use ByDomain\ArchIM\Catalog\CategoryTree;
use ByDomain\ArchIM\Catalog\Completeness\CompletenessRules;
use ByDomain\ArchIM\Catalog\Completeness\ConfiguredCompletenessRules;
use ByDomain\ArchIM\Catalog\Entry\EntriesOfProducts;
use ByDomain\ArchIM\Catalog\Entry\OfferableProducts;
use ByDomain\ArchIM\Catalog\Fixtures\RecordingDistributedBus;
use ByDomain\ArchIM\Catalog\Infrastructure\Config\CatalogConfig;
use ByDomain\ArchIM\Catalog\Infrastructure\Converter\CatalogEntryEventConverters;
use ByDomain\ArchIM\Catalog\Infrastructure\Converter\CatalogEntryIdConverter;
use ByDomain\ArchIM\Catalog\Infrastructure\Converter\CategoryTreeEventConverters;
use ByDomain\ArchIM\Catalog\Infrastructure\Party\CatalogParties;
use ByDomain\ArchIM\Catalog\Infrastructure\Product\CatalogProducts;
use ByDomain\ArchIM\Catalog\Infrastructure\Product\EntriesOfWithdrawnProducts;
use ByDomain\ArchIM\Catalog\Infrastructure\Product\ProductConnections;
use ByDomain\ArchIM\Catalog\Infrastructure\PublicEvent\CatalogHistory;
use ByDomain\ArchIM\Catalog\Infrastructure\PublicEvent\CatalogPublicEventTranslator;
use ByDomain\ArchIM\Catalog\Infrastructure\ReadModel\CatalogEntriesProjection;
use ByDomain\ArchIM\Catalog\Infrastructure\ReadModel\CategoriesProjection;
use ByDomain\ArchIM\Catalog\Infrastructure\ReadModel\DbalCatalogQueries;
use ByDomain\ArchIM\Catalog\PublishedLanguage\CatalogEntryGateway;
use ByDomain\ArchIM\Catalog\PublishedLanguage\CategoryTreeGateway;
use ByDomain\ArchIM\Catalog\ReadModel\CatalogQueriesGateway;
use ByDomain\ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use ByDomain\ArchIM\Messaging\Outbox\PublicEventOutbox;
use ByDomain\ArchIM\Messaging\Republication\PublicEventRepublication;
use ByDomain\ArchIM\Messaging\Republication\RepublicationGateway;
use ByDomain\ArchIM\Messaging\Republication\RepublishableHistory;
use ByDomain\ArchIM\Messaging\Republication\RepublishedPublicEventReceiver;
use Doctrine\DBAL\Connection;
use Ecotone\Dbal\Configuration\DbalConfiguration;
use Ecotone\Dbal\DbalConnection;
use Ecotone\EventSourcing\EventSourcingConfiguration;
use Ecotone\Lite\EcotoneLite;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Config\ModulePackageList;
use Ecotone\Messaging\Config\ServiceConfiguration;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use Ecotone\Modelling\DistributedBus;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\TestCase;

/**
 * Catalog as it runs in its deployment, for the integration tests: the entry stream in the PDO event store, the
 * synchronous read models of entries and categories, Catalog's records of Product's definitions, relationships and
 * links and of Party's names with their receivers, the public event outbox and the `catalog.product_events`,
 * `catalog.party_events` and `catalog.housekeeping` DBAL channels, all on one connection. The Distributed Bus the outbox forwards to is recorded.
 */
final class CatalogDatabase
{
    private static ?DbalConnectionFactory $previous = null;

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

    public static function bootstrap(RecordingDistributedBus $distributedBus = new RecordingDistributedBus(), CompletenessRules $rules = new ConfiguredCompletenessRules()): FlowTestSupport
    {
        // PHPUnit keeps every test, and the Ecotone it holds, until the run ends: the previous test's connection is
        // closed here, or the integration suite runs out of PostgreSQL's connections
        self::$previous?->createContext()->getDbalConnection()->close();
        $connectionFactory = self::$previous = new DbalConnectionFactory(self::databaseDsn());
        self::migrate();
        $products = new CatalogProducts($connectionFactory);
        $queries = new DbalCatalogQueries($connectionFactory, $rules);
        $services = [
            new CatalogEntryEventConverters(),
            new CategoryTreeEventConverters(),
            new CategoriesProjection($connectionFactory),
            new CatalogEntryIdConverter(),
            new CatalogPublicEventTranslator(),
            new CatalogEntriesProjection($connectionFactory),
            $queries,
            $products,
            new ProductConnections($connectionFactory),
            new CatalogParties($connectionFactory),
            new EntriesOfWithdrawnProducts(),
            new PublicEventOutbox(),
            new PublicEventRepublication(page: 3), // a small page, so that even a fresh database reads several
            new RepublishedPublicEventReceiver(),
            new JsonArrayConverter(),
        ];

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [CatalogEntry::class, CatalogEntryGateway::class, CategoryTree::class, CategoryTreeGateway::class, CatalogQueriesGateway::class, RepublicationGateway::class, ...array_map(get_class(...), $services)],
            containerOrAvailableServices: [
                ...$services,
                OfferableProducts::class => $products,
                EntriesOfProducts::class => $queries,
                Categories::class => $queries,
                RepublishableHistory::class => CatalogHistory::republishable(),
                DbalConnectionFactory::class => $connectionFactory,
                DistributedBus::class => $distributedBus,
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withServiceName('catalog')
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::DBAL_PACKAGE, ModulePackageList::EVENT_SOURCING_PACKAGE, ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects([
                    DbalConfiguration::createWithDefaults()->withTransactionOnCommandBus(true),
                    EventSourcingConfiguration::createWithDefaults(),
                    ...OutboxConfig::extensionObjects(),
                    ...CatalogConfig::extensionObjects(),
                ]),
            addInMemoryStateStoredRepository: false,
            addInMemoryEventSourcedRepository: false,
        );
    }

    /** What the module's migration will do: the tables commands read before their events or projections arrive. */
    public static function migrate(): void
    {
        foreach ([...CatalogProducts::schemaSql(), ...ProductConnections::schemaSql(), ...CatalogParties::schemaSql(), ...CatalogEntriesProjection::schemaSql(), ...CategoriesProjection::schemaSql()] as $statement) {
            self::connection()->executeStatement($statement);
        }
    }

    public static function drain(FlowTestSupport $ecotone, string $channel): void
    {
        $ecotone->run($channel, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));
    }

    /** Messages waiting on a channel (0 before the table exists). */
    public static function waiting(string $channel): int
    {
        try {
            return (int) self::connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [$channel]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            return 0;
        }
    }

    public static function clearChannel(string $channel): void
    {
        try {
            self::connection()->executeStatement('DELETE FROM enqueue WHERE queue = ?', [$channel]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
        }
    }

    /**
     * Messages waiting in an outbox channel.
     *
     * @return list<array{name: string, eventId: string, occurredAt: int, payload: array<string, mixed>, consumer: ?string}>
     */
    public static function waitingIn(string $channel): array
    {
        try {
            $rows = self::connection()->fetchAllAssociative('SELECT body, properties FROM enqueue WHERE queue = ? ORDER BY published_at, id', [$channel]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            return [];
        }

        return array_map(static function (array $row): array {
            $headers = json_decode($row['properties'], true, flags: \JSON_THROW_ON_ERROR);

            return [
                'name' => $headers['public.name'],
                'eventId' => $headers['public.eventId'],
                'occurredAt' => (int) $headers['public.occurredAt'],
                'payload' => json_decode($row['body'], true, flags: \JSON_THROW_ON_ERROR),
                'consumer' => $headers[PublicEventRepublication::CONSUMER] ?? null,
            ];
        }, $rows);
    }

    public static function connection(): Connection
    {
        return DbalConnection::fromDsn(self::databaseDsn())->createContext()->getDbalConnection();
    }
}
