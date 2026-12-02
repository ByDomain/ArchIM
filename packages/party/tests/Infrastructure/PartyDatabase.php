<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure;

use ByDomain\ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use ByDomain\ArchIM\Messaging\Outbox\PublicEventOutbox;
use ByDomain\ArchIM\Messaging\Republication\PublicEventRepublication;
use ByDomain\ArchIM\Messaging\Republication\RepublicationGateway;
use ByDomain\ArchIM\Messaging\Republication\RepublishableHistory;
use ByDomain\ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy;
use ByDomain\ArchIM\Party\Address\AddressDefiningPolicy\NoDuplicateAddressesPolicy;
use ByDomain\ArchIM\Party\Capability\CapabilityDefiningPolicy\AlwaysAllowCapabilityDefiningPolicy;
use ByDomain\ArchIM\Party\Capability\CapabilityDefiningPolicy\CapabilityDefiningPolicy;
use ByDomain\ArchIM\Party\Fixture\RecordingDistributedBus;
use ByDomain\ArchIM\Party\Infrastructure\Config\PartyConfig;
use ByDomain\ArchIM\Party\Infrastructure\Distributed\PartyCommandsReceiver;
use ByDomain\ArchIM\Party\Infrastructure\PersonalData\PartyPersonalDataKeys;
use ByDomain\ArchIM\Party\Infrastructure\PublicEvent\PartyHistory;
use ByDomain\ArchIM\Party\Infrastructure\ReadModel\AddressesProjection;
use ByDomain\ArchIM\Party\Infrastructure\ReadModel\DbalPartyQueries;
use ByDomain\ArchIM\Party\Infrastructure\ReadModel\PartiesProjection;
use ByDomain\ArchIM\Party\Infrastructure\ReadModel\RelationshipsProjection;
use ByDomain\ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\AlwaysAllowPartyRelationshipDefiningPolicy;
use ByDomain\ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\PartyRelationshipDefiningPolicy;
use ByDomain\ArchIM\Party\PartyServices;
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
 * Party as it runs in its deployment, for the integration tests: the four streams in the PDO event store, the
 * synchronous read model projections and the public event outbox, all on one connection. The Distributed Bus the outbox
 * forwards to is recorded.
 */
final class PartyDatabase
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
            ...PartyServices::all(PartyPersonalDataKeys::in($connectionFactory)),
            new PartiesProjection($connectionFactory),
            new AddressesProjection($connectionFactory),
            new RelationshipsProjection($connectionFactory),
            new DbalPartyQueries($connectionFactory),
            new PublicEventOutbox(),
            new PublicEventRepublication(page: 3), // a small page, so that even a fresh database reads several
            new PartyCommandsReceiver(),
            new JsonArrayConverter(),
        ];
        $classes = [...PartyServices::modelClasses(), ...self::readSideClasses(), ...array_map(get_class(...), array_values($services)), RepublicationGateway::class];
        if ($extraService !== null) {
            $services[] = $extraService;
            $classes[] = $extraService::class;
        }

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: array_values(array_unique($classes)),
            containerOrAvailableServices: [
                ...$services,
                AddressDefiningPolicy::class => new NoDuplicateAddressesPolicy(),
                CapabilityDefiningPolicy::class => new AlwaysAllowCapabilityDefiningPolicy(),
                PartyRelationshipDefiningPolicy::class => new AlwaysAllowPartyRelationshipDefiningPolicy(),
                DbalConnectionFactory::class => $connectionFactory,
                DistributedBus::class => $distributedBus,
                RepublishableHistory::class => PartyHistory::republishable(),
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withServiceName('party')
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::DBAL_PACKAGE, ModulePackageList::EVENT_SOURCING_PACKAGE, ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects([
                    DbalConfiguration::createWithDefaults()->withTransactionOnCommandBus(true),
                    EventSourcingConfiguration::createWithDefaults(),
                    ...OutboxConfig::extensionObjects(),
                    ...PartyConfig::durableInMemory(),
                ]),
            addInMemoryStateStoredRepository: false,
            addInMemoryEventSourcedRepository: false,
        );
    }

    /**
     * What the module's migration will do: the tables Ecotone does not create, and those read before their projection
     * ran (the parties, read by `PartyCommandsReceiver`).
     */
    public static function migrate(): void
    {
        foreach ([...PartyPersonalDataKeys::schemaSql(), ...PartiesProjection::schemaSql()] as $statement) {
            self::connection()->executeStatement($statement);
        }
    }

    /** Rows of the public event outbox (0 before the table exists). */
    public static function outboxRows(): int
    {
        try {
            return (int) self::connection()->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [OutboxConfig::CHANNEL]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
            return 0;
        }
    }

    public static function clearOutbox(): void
    {
        try {
            self::connection()->executeStatement('DELETE FROM enqueue WHERE queue = ?', [OutboxConfig::CHANNEL]);
        } catch (\Doctrine\DBAL\Exception\TableNotFoundException) {
        }
    }

    /**
     * Messages waiting in an outbox channel, as `[public name, public.eventId, public.occurredAt, payload, target]`.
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

    /** Events of the aggregate `$id` in the stream `$stream`. */
    public static function eventsOf(string $stream, string $id): int
    {
        $table = self::connection()->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [$stream]);

        return $table === false ? 0 : (int) self::connection()->fetchOne(\sprintf('SELECT count(*) FROM %s WHERE metadata->>\'_aggregate_id\' = ?', $table), [$id]);
    }

    public static function connection(): Connection
    {
        return DbalConnection::fromDsn(self::databaseDsn())->createContext()->getDbalConnection();
    }

    /** @return list<class-string> */
    private static function readSideClasses(): array
    {
        return [\ByDomain\ArchIM\Party\ReadModel\PartyQueriesGateway::class];
    }
}
