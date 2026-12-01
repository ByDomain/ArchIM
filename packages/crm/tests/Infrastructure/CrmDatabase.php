<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Infrastructure;

use ByDomain\ArchIM\Crm\Consent;
use ByDomain\ArchIM\Crm\Fixtures\RecordingDistributedBus;
use ByDomain\ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ByDomain\ArchIM\Crm\Infrastructure\Converter\ConsentEventConverters;
use ByDomain\ArchIM\Crm\Infrastructure\Converter\ConsentIdConverter;
use ByDomain\ArchIM\Crm\Infrastructure\Converter\InteractionEventConverters;
use ByDomain\ArchIM\Crm\Infrastructure\Converter\InteractionIdConverter;
use ByDomain\ArchIM\Crm\Infrastructure\Party\CrmParties;
use ByDomain\ArchIM\Crm\Infrastructure\PersonalData\CrmPersonalDataKeys;
use ByDomain\ArchIM\Crm\Infrastructure\PublicEvent\CrmHistory;
use ByDomain\ArchIM\Crm\Infrastructure\PublicEvent\CrmPublicEventTranslator;
use ByDomain\ArchIM\Crm\Infrastructure\ReadModel\ConsentsProjection;
use ByDomain\ArchIM\Crm\Infrastructure\ReadModel\DbalCrmQueries;
use ByDomain\ArchIM\Crm\Infrastructure\ReadModel\TimelineProjection;
use ByDomain\ArchIM\Crm\Interaction;
use ByDomain\ArchIM\Crm\Party\KnownParties;
use ByDomain\ArchIM\Crm\PublishedLanguage\ConsentGateway;
use ByDomain\ArchIM\Crm\PublishedLanguage\InteractionGateway;
use ByDomain\ArchIM\Crm\ReadModel\CrmQueriesGateway;
use ByDomain\ArchIM\Infrastructure\Converter\JsonArrayConverter;
use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use ByDomain\ArchIM\Messaging\Outbox\PublicEventOutbox;
use ByDomain\ArchIM\Messaging\Republication\PublicEventRepublication;
use ByDomain\ArchIM\Messaging\Republication\RepublicationGateway;
use ByDomain\ArchIM\Messaging\Republication\RepublishableHistory;
use ByDomain\ArchIM\Messaging\Republication\RepublishedPublicEventReceiver;
use ByDomain\ArchIM\PersonalData\PersonalDataKeys;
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
 * CRM as it runs in its deployment, for the integration tests: the interaction stream in the PDO event store with its
 * personal data sealed by CRM's own keys, the timeline read model, CRM's record of Party's parties with its receivers,
 * the public event outbox and the `crm.party_events` DBAL channel, all on one connection. The Distributed Bus the
 * outbox forwards to is recorded.
 */
final class CrmDatabase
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
        self::migrate();
        $keys = CrmPersonalDataKeys::in($connectionFactory);
        $parties = new CrmParties($connectionFactory);
        $services = [
            new InteractionEventConverters($keys),
            new InteractionIdConverter(),
            new ConsentEventConverters($keys),
            new ConsentIdConverter(),
            new ConsentsProjection($connectionFactory),
            new CrmPublicEventTranslator(),
            new TimelineProjection($connectionFactory),
            new DbalCrmQueries($connectionFactory),
            $parties,
            new PublicEventOutbox(),
            new PublicEventRepublication(page: 3), // a small page, so that even a fresh database reads several
            new RepublishedPublicEventReceiver(),
            new JsonArrayConverter(),
        ];

        return EcotoneLite::bootstrapFlowTesting(
            classesToResolve: [Interaction::class, InteractionGateway::class, Consent::class, ConsentGateway::class, CrmQueriesGateway::class, RepublicationGateway::class, ...array_map(get_class(...), $services)],
            containerOrAvailableServices: [
                ...$services,
                KnownParties::class => $parties,
                PersonalDataKeys::class => $keys,
                RepublishableHistory::class => CrmHistory::republishable(),
                DbalConnectionFactory::class => $connectionFactory,
                DistributedBus::class => $distributedBus,
            ],
            configuration: ServiceConfiguration::createWithDefaults()
                ->withEnvironment('test')
                ->withServiceName('crm')
                ->withSkippedModulePackageNames(ModulePackageList::allPackagesExcept([ModulePackageList::DBAL_PACKAGE, ModulePackageList::EVENT_SOURCING_PACKAGE, ModulePackageList::ASYNCHRONOUS_PACKAGE]))
                ->withExtensionObjects([
                    DbalConfiguration::createWithDefaults()->withTransactionOnCommandBus(true),
                    EventSourcingConfiguration::createWithDefaults(),
                    ...OutboxConfig::extensionObjects(),
                    ...CrmConfig::extensionObjects(),
                ]),
            addInMemoryStateStoredRepository: false,
            addInMemoryEventSourcedRepository: false,
        );
    }

    /** What the module's migration will do: the tables commands and erasures read before their events arrive. */
    public static function migrate(): void
    {
        foreach ([...CrmPersonalDataKeys::schemaSql(), ...CrmParties::schemaSql(), ...TimelineProjection::schemaSql(), ...ConsentsProjection::schemaSql()] as $statement) {
            self::connection()->executeStatement($statement);
        }
    }

    public static function drain(FlowTestSupport $ecotone, string $channel): void
    {
        $ecotone->run($channel, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));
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

    /** The stored payloads of an interaction's events, as text. */
    public static function storedEventsOf(string $interaction): string
    {
        $table = self::connection()->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [Interaction::STREAM]);

        return $table === false ? '' : implode("\n", self::connection()->fetchFirstColumn(\sprintf('SELECT payload::text FROM %s WHERE metadata->>\'_aggregate_id\' = ?', $table), [$interaction]));
    }

    public static function connection(): Connection
    {
        return DbalConnection::fromDsn(self::databaseDsn())->createContext()->getDbalConnection();
    }
}
