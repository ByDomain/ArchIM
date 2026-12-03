<?php

declare(strict_types=1);

namespace ArchIM\Product\Infrastructure;

use ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Messaging\Outbox\PublicEventOutbox;
use ArchIM\Messaging\Republication\PublicEventRepublication;
use ArchIM\Messaging\Republication\RepublicationGateway;
use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\Messaging\Republication\RepublishedPublicEventReceiver;
use ArchIM\Product\Fixtures\RecordingDistributedBus;
use ArchIM\Product\Infrastructure\Config\ProductConfig;
use ArchIM\Product\Infrastructure\Converter\DefinitionEventConverters;
use ArchIM\Product\Infrastructure\Converter\ProductIdentifierConverter;
use ArchIM\Product\Infrastructure\Converter\ProductPartyLinkEventConverters;
use ArchIM\Product\Infrastructure\Converter\ProductPartyLinkIdConverter;
use ArchIM\Product\Infrastructure\Converter\ProductRelationshipEventConverters;
use ArchIM\Product\Infrastructure\Converter\ProductRelationshipIdConverter;
use ArchIM\Product\Infrastructure\Party\KnownParties;
use ArchIM\Product\Infrastructure\PublicEvent\ProductHistory;
use ArchIM\Product\Infrastructure\PublicEvent\ProductPublicEventTranslator;
use ArchIM\Product\Infrastructure\ReadModel\DbalProductGraph;
use ArchIM\Product\Infrastructure\ReadModel\DbalProductPartyLinkGraph;
use ArchIM\Product\Infrastructure\ReadModel\DbalProductQueries;
use ArchIM\Product\Infrastructure\ReadModel\DefinitionVersionsProjection;
use ArchIM\Product\Infrastructure\ReadModel\ProductPartyLinksProjection;
use ArchIM\Product\Infrastructure\ReadModel\ProductRelationshipsProjection;
use ArchIM\Product\PartyLink\Policy\ProductPartyLinkDefiningPolicy;
use ArchIM\Product\PartyLink\Policy\ProductPartyLinkPolicies;
use ArchIM\Product\PartyLink\ProductPartyLinkGraph;
use ArchIM\Product\ProductDefinition;
use ArchIM\Product\ProductPartyLink;
use ArchIM\Product\ProductRelationship;
use ArchIM\Product\PublishedLanguage\PartyId;
use ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use ArchIM\Product\PublishedLanguage\ProductPartyLinkGateway;
use ArchIM\Product\PublishedLanguage\ProductRelationshipGateway;
use ArchIM\Product\ReadModel\ProductQueriesGateway;
use ArchIM\Product\Relationship\Policy\ProductRelationshipDefiningPolicy;
use ArchIM\Product\Relationship\Policy\ProductRelationshipPolicies;
use ArchIM\Product\Relationship\ProductGraph;
use ArchIM\Product\Relationship\RelationshipsOfWithdrawnDefinitions;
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
 * Product as it runs in its deployment, for the integration tests: the definition, relationship and party link streams
 * in the PDO event store, the synchronous read models (read by the defining policies through `DbalProductGraph` and
 * `DbalProductPartyLinkGraph`), the receiver of Party's registrations, the public event outbox and the
 * `product.housekeeping` and `product.party_events` DBAL channels, all on one connection. The Distributed Bus the
 * outbox forwards to is recorded.
 */
final class ProductDatabase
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

    public static function bootstrap(RecordingDistributedBus $distributedBus = new RecordingDistributedBus(), ?object $extraService = null): FlowTestSupport
    {
        // PHPUnit keeps every test, and the Ecotone it holds, until the run ends: the previous test's connection is
        // closed here, or the integration suite runs out of PostgreSQL's connections
        self::$previous?->createContext()->getDbalConnection()->close();
        $connectionFactory = self::$previous = new DbalConnectionFactory(self::databaseDsn());
        self::migrate();
        $services = [
            new DefinitionEventConverters(),
            new ProductRelationshipEventConverters(),
            new ProductPartyLinkEventConverters(),
            new ProductIdentifierConverter(),
            new ProductRelationshipIdConverter(),
            new ProductPartyLinkIdConverter(),
            new ProductPublicEventTranslator(),
            new DefinitionVersionsProjection($connectionFactory),
            new ProductRelationshipsProjection($connectionFactory),
            new ProductPartyLinksProjection($connectionFactory),
            new DbalProductQueries($connectionFactory),
            new KnownParties($connectionFactory),
            new RelationshipsOfWithdrawnDefinitions(),
            new PublicEventOutbox(),
            new PublicEventRepublication(page: 3), // a small page, so that even a fresh database reads several
            new RepublishedPublicEventReceiver(),
            new JsonArrayConverter(),
        ];
        if ($extraService !== null) {
            $services[] = $extraService;
        }

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [
                ...self::eventClasses(),
                ProductDefinition::class, ProductDefinitionGateway::class,
                ProductRelationship::class, ProductRelationshipGateway::class,
                ProductPartyLink::class, ProductPartyLinkGateway::class,
                ProductQueriesGateway::class, RepublicationGateway::class,
                ...array_map(get_class(...), $services),
            ],
            containerOrAvailableServices: [
                ...$services,
                ProductGraph::class => new DbalProductGraph($connectionFactory),
                ProductRelationshipDefiningPolicy::class => ProductRelationshipPolicies::defaults(),
                ProductPartyLinkGraph::class => new DbalProductPartyLinkGraph($connectionFactory),
                ProductPartyLinkDefiningPolicy::class => ProductPartyLinkPolicies::defaults(),
                DbalConnectionFactory::class => $connectionFactory,
                DistributedBus::class => $distributedBus,
                RepublishableHistory::class => ProductHistory::republishable(),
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

    /**
     * What the module's migration will do: the read models the defining policies read, and Product's record of the
     * parties Party registered, exist before the first command or event.
     */
    public static function migrate(): void
    {
        foreach ([...DefinitionVersionsProjection::schemaSql(), ...ProductRelationshipsProjection::schemaSql(), ...ProductPartyLinksProjection::schemaSql(), ...KnownParties::schemaSql()] as $statement) {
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

    /** Messages waiting on `product.party_events` (0 before the table exists). */
    public static function partyEventMessages(): int
    {
        try {
            return (int) self::connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [ProductConfig::PARTY_EVENTS]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            return 0;
        }
    }

    /** As if Party's registration of `party` had arrived (the receiver itself is tested in `ProductPartyLinkIntegrationTest`). */
    public static function knowParty(PartyId $party): void
    {
        self::connection()->executeStatement(
            'INSERT INTO ' . KnownParties::TABLE . " (party_id, kind, version, registered_at) VALUES (?, 'organization', 1, now()) ON CONFLICT DO NOTHING",
            [(string) $party],
        );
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

    public static function clearChannel(string $channel): void
    {
        try {
            self::connection()->executeStatement('DELETE FROM enqueue WHERE queue = ?', [$channel]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
        }
    }

    /** @return list<string> the names an aggregate's events are stored under, in order */
    public static function storedEventNames(string $stream, string $aggregateId): array
    {
        $table = self::connection()->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [$stream]);

        return $table === false ? [] : self::connection()->fetchFirstColumn(\sprintf('SELECT event_name FROM %s WHERE metadata->>\'_aggregate_id\' = ? ORDER BY no', $table), [$aggregateId]);
    }

    public static function connection(): Connection
    {
        return DbalConnection::fromDsn(self::databaseDsn())->createContext()->getDbalConnection();
    }

    /**
     * The module's private events, so that Ecotone stores them under their `#[NamedEvent]` names, as a deployment that
     * scans the namespace does; an event class Ecotone has not resolved is stored under its class name.
     *
     * @return list<class-string>
     */
    private static function eventClasses(): array
    {
        return array_map(static fn(string $file): string => 'ArchIM\\Product\\Event\\' . basename($file, '.php'), glob(__DIR__ . '/../../src/Event/*.php') ?: []);
    }
}
