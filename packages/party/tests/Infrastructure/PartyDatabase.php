<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure;

use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use ByDomain\ArchIM\Messaging\Outbox\PublicEventOutbox;
use ByDomain\ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy;
use ByDomain\ArchIM\Party\Address\AddressDefiningPolicy\NoDuplicateAddressesPolicy;
use ByDomain\ArchIM\Party\Capability\CapabilityDefiningPolicy\AlwaysAllowCapabilityDefiningPolicy;
use ByDomain\ArchIM\Party\Capability\CapabilityDefiningPolicy\CapabilityDefiningPolicy;
use ByDomain\ArchIM\Party\Fixture\RecordingDistributedBus;
use ByDomain\ArchIM\Party\Infrastructure\PersonalData\DbalPersonalDataKeys;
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
            ...PartyServices::all(new DbalPersonalDataKeys($connectionFactory)),
            new PartiesProjection($connectionFactory),
            new AddressesProjection($connectionFactory),
            new RelationshipsProjection($connectionFactory),
            new DbalPartyQueries($connectionFactory),
            new PublicEventOutbox(),
        ];
        $classes = [...PartyServices::modelClasses(), ...self::readSideClasses(), ...array_map(get_class(...), array_values($services))];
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
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withServiceName('party')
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

    /** What the module's migration will do: the tables that are not created by Ecotone or by a projection. */
    public static function migrate(): void
    {
        foreach (DbalPersonalDataKeys::schemaSql() as $statement) {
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
