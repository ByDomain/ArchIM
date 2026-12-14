<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle;

use ArchIM\Crm\Infrastructure\Config\CrmConfig;
use ArchIM\Crm\Infrastructure\CrmAssembly;
use ArchIM\Crm\Infrastructure\PersonalData\CrmPersonalDataKeys;
use ArchIM\Crm\Infrastructure\ReadModel\TimelineProjection;
use ArchIM\Crm\Interaction;
use ArchIM\Crm\Interaction\InteractionContent;
use ArchIM\Crm\Interaction\InteractionKind;
use ArchIM\Crm\PublishedLanguage\Command\RecordInteraction;
use ArchIM\Crm\PublishedLanguage\InteractionGateway;
use ArchIM\Crm\PublishedLanguage\InteractionId;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\CrmSymfonyBundle\App\CrmKernel;
use ArchIM\CrmSymfonyBundle\App\OwnersTell;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\SecuritySymfonyBundle\Ecotone\SecurityContext;
use ArchIM\Testing\JsonSchemaContract;
use ArchIM\Testing\Kernel\ExceptionHandlers;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\DBAL\Tools\DsnParser;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * CRM's bundle in a kernel on PostgreSQL: what a deployment runs, its migrations, its catalogue sent to Access, and a
 * change through the kernel reaching the read model and the outbox, sealed with CRM's own keys and erased with them.
 */
#[Group('integration')]
final class CrmBundleIntegrationTest extends TestCase
{
    private ExceptionHandlers $exceptionHandlers;

    /**
     * The integration tests share one database: a message another test left on CRM's channels would be handled
     * before this test's own (a run handles the oldest), so the channels start empty.
     */
    protected function setUp(): void
    {
        $this->exceptionHandlers = ExceptionHandlers::snapshot();
        $connection = DriverManager::getConnection(new DsnParser(['pgsql' => 'pdo_pgsql'])->parse(CrmKernel::databaseDsn()));
        try {
            foreach ([CrmConfig::PARTY_EVENTS, CrmConfig::PARTY_COMMANDS, OutboxConfig::CHANNEL] as $channel) {
                $connection->executeStatement('DELETE FROM enqueue WHERE queue = ?', [$channel]);
            }
        } catch (TableNotFoundException) {
            // a database no kernel has set up yet holds no messages
        } finally {
            $connection->close();
        }
    }

    protected function tearDown(): void
    {
        $this->exceptionHandlers->restore();
    }

    /**
     * Party's public event received on the kernel's DBAL channel, then an interaction through the kernel: allowed against
     * CRM's record of the parties, projected, published through the outbox, its subject sealed with CRM's own key; and
     * Party's erasure forgets that key and clears the timeline.
     */
    #[Test]
    public function an_interaction_with_a_party_the_kernel_was_told_of_is_recorded_sealed_with_crm_s_keys_and_erased(): void
    {
        [$kernel, $connection] = $this->deployed();
        $interactions = $kernel->getContainer()->get('test.service_container')->get(InteractionGateway::class);
        \assert($interactions instanceof InteractionGateway);
        $outbox = $this->waiting($connection, OutboxConfig::CHANNEL);
        $person = PartyId::random();
        OwnersTell::personRegistered($kernel, (string) $person);
        $id = InteractionId::random();
        $subject = 'Rozmowa ' . bin2hex(random_bytes(6));

        $interactions->record(new RecordInteraction($id, $person, new InteractionContent(InteractionKind::of('call'), new \DateTimeImmutable('2026-12-14T10:00:00+00:00'), [], $subject), new \DateTimeImmutable('2026-12-14T10:00:00+00:00')));

        self::assertSame($subject, $connection->fetchOne('SELECT subject FROM ' . TimelineProjection::TABLE . ' WHERE interaction_id = ?', [(string) $id]), 'projected');
        self::assertSame($outbox + 1, $this->waiting($connection, OutboxConfig::CHANNEL), 'published through the outbox');
        self::assertSame(1, (int) $connection->fetchOne('SELECT count(*) FROM ' . CrmPersonalDataKeys::TABLE . ' WHERE party_id = ?', [(string) $person]), 'sealed with a key of CRM\'s own table');
        self::assertStringNotContainsString($subject, (string) $connection->fetchOne("SELECT string_agg(payload::text, '') FROM " . self::stream($connection) . ' WHERE metadata->>\'_aggregate_id\' = ?', [(string) $id]), 'stored sealed');

        OwnersTell::personalDataErased($kernel, (string) $person, '2026-12-14T11:00:00.000000+00:00');

        self::assertSame(0, (int) $connection->fetchOne('SELECT count(*) FROM ' . CrmPersonalDataKeys::TABLE . ' WHERE party_id = ?', [(string) $person]), 'the key forgotten');
        self::assertNull($connection->fetchOne('SELECT subject FROM ' . TimelineProjection::TABLE . ' WHERE interaction_id = ?', [(string) $id]), 'the timeline cleared');
    }

    /** A step of every deploy: CRM's catalogue in the kernel's outbox, forwarded to Access (ADR 0017). */
    #[Test]
    public function crm_s_catalogue_goes_to_the_outbox_at_deploy(): void
    {
        [$kernel, $connection] = $this->deployed();
        $connection->executeStatement('DELETE FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]);

        $this->console($kernel, ['command' => 'archim:security:publish-catalogues']);

        $stored = $connection->fetchFirstColumn('SELECT body FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]);
        self::assertCount(1, $stored);
        $catalogue = json_decode((string) $stored[0], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($catalogue);
        JsonSchemaContract::assertMatches(__DIR__ . '/../../access-contract/schema/distributed/access.replace_permission_catalogue.json', $catalogue);
        self::assertSame('crm', $catalogue['module']);
        self::assertSame(['crm.view', 'crm.edit', 'crm.sell', 'crm.erase'], array_column($catalogue['permissions'], 'permission'));
    }

    #[Test]
    public function the_migrations_create_crm_s_tables_where_they_have_not_run(): void
    {
        $kernel = new CrmKernel();
        $kernel->boot();
        $connection = self::connection($kernel);
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $tables = self::tables();
        $connection->executeStatement('DROP TABLE IF EXISTS ' . implode(', ', $tables) . ' CASCADE');
        $connection->executeStatement("DELETE FROM doctrine_migration_versions WHERE version LIKE 'ArchIM%CrmSymfonyBundle%'");

        // a later deployment: another process, so another kernel; Doctrine freezes a migration once it has run, and
        // never runs one twice in a process
        $this->console(new CrmKernel(), ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);

        foreach ($tables as $table) {
            self::assertNotNull($connection->fetchOne('SELECT to_regclass(?)', [$table]), $table);
        }
    }

    /** @return list<string> the tables of the module's migration */
    private static function tables(): array
    {
        $tables = [];
        foreach (new CrmAssembly()->schemaSql() as $statement) {
            if (preg_match('/^CREATE TABLE IF NOT EXISTS (\w+)/', trim($statement), $match) === 1) {
                $tables[] = $match[1];
            }
        }
        self::assertCount(8, $tables);

        return $tables;
    }

    /** @return array{CrmKernel, Connection} a kernel whose deployment ran its migrations */
    private function deployed(): array
    {
        $kernel = new CrmKernel();
        $kernel->boot();
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $this->console($kernel, ['command' => 'ecotone:migration:database:setup', '--initialize' => true]);

        return [$kernel, self::connection($kernel)];
    }

    /** The table of the interactions' stream in the kernel's event store. */
    private static function stream(Connection $connection): string
    {
        $table = $connection->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [Interaction::STREAM]);
        self::assertIsString($table);

        return $table;
    }

    private static function connection(CrmKernel $kernel): Connection
    {
        $connection = $kernel->getContainer()->get('test.service_container')->get('doctrine.dbal.default_connection');
        \assert($connection instanceof Connection);

        return $connection;
    }

    private function waiting(Connection $connection, string $channel): int
    {
        return (int) $connection->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [$channel]);
    }

    /** @param array<string, mixed> $input */
    private function console(CrmKernel $kernel, array $input): void
    {
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        self::assertSame(0, $application->run(new ArrayInput($input), $output), $output->fetch());
    }
}
