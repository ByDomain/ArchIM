<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle;

use ArchIM\Catalog\Entry\Channel;
use ArchIM\Catalog\Entry\EntryContent;
use ArchIM\Catalog\Entry\EntryText;
use ArchIM\Catalog\Entry\Locale;
use ArchIM\Catalog\Infrastructure\CatalogAssembly;
use ArchIM\Catalog\Infrastructure\Config\CatalogConfig;
use ArchIM\Catalog\Infrastructure\ReadModel\CatalogEntriesProjection;
use ArchIM\Catalog\PublishedLanguage\CatalogEntryGateway;
use ArchIM\Catalog\PublishedLanguage\CatalogEntryId;
use ArchIM\Catalog\PublishedLanguage\Command\CreateCatalogEntry;
use ArchIM\Catalog\PublishedLanguage\Command\PublishCatalogEntry;
use ArchIM\Catalog\PublishedLanguage\ProductId;
use ArchIM\CatalogSymfonyBundle\App\CatalogKernel;
use ArchIM\CatalogSymfonyBundle\App\OwnersTell;
use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\SecuritySymfonyBundle\Ecotone\SecurityContext;
use ArchIM\Testing\JsonSchemaContract;
use ArchIM\Testing\Kernel\ExceptionHandlers;
use ArchIM\Validity;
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
 * Catalog's bundle in a kernel on PostgreSQL: what a deployment runs, its migrations, its catalogue sent to Access,
 * and a change through the kernel reaching the read model and the outbox.
 */
#[Group('integration')]
final class CatalogBundleIntegrationTest extends TestCase
{
    private ExceptionHandlers $exceptionHandlers;

    /**
     * The integration tests share one database: a message another test left on Catalog's channels would be handled
     * before this test's own (a run handles the oldest), so the channels start empty.
     */
    protected function setUp(): void
    {
        $this->exceptionHandlers = ExceptionHandlers::snapshot();
        $connection = DriverManager::getConnection(new DsnParser(['pgsql' => 'pdo_pgsql'])->parse(CatalogKernel::databaseDsn()));
        try {
            foreach ([CatalogConfig::PRODUCT_EVENTS, CatalogConfig::PRODUCT_ATTRIBUTION_EVENTS, CatalogConfig::PARTY_EVENTS, CatalogConfig::HOUSEKEEPING, OutboxConfig::CHANNEL] as $channel) {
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
     * Product's public event received on the kernel's DBAL channel, then an entry through the kernel: allowed against
     * Catalog's record of the definition, projected, and published through the outbox.
     */
    #[Test]
    public function an_entry_of_a_definition_the_kernel_was_told_of_is_projected_and_published(): void
    {
        [$kernel, $connection] = $this->deployed();
        $entries = $kernel->getContainer()->get('test.service_container')->get(CatalogEntryGateway::class);
        \assert($entries instanceof CatalogEntryGateway);
        $outbox = $this->waiting($connection, OutboxConfig::CHANNEL);
        $product = 'pen-' . bin2hex(random_bytes(6));
        OwnersTell::productTypePublished($kernel, $product, 1, 'Pen P-100', '2026-12-01T00:00:00.000000+00:00');
        $id = CatalogEntryId::random();
        $content = new EntryContent([new EntryText(Locale::of('pl-PL'), 'Długopis P-100')], [Channel::of('web')], Validity::from(new \DateTimeImmutable('2026-12-01T00:00:00+00:00')));

        $entries->create(new CreateCatalogEntry($id, ProductId::of($product), $content, new \DateTimeImmutable('2026-12-14T10:00:00+00:00')));
        $entries->publish(new PublishCatalogEntry($id, new \DateTimeImmutable('2026-12-14T10:00:00+00:00')));

        self::assertSame($product, $connection->fetchOne('SELECT product_id FROM ' . CatalogEntriesProjection::TABLE . ' WHERE entry_id = ?', [(string) $id]), 'projected');
        self::assertSame($outbox + 1, $this->waiting($connection, OutboxConfig::CHANNEL), 'published through the outbox, the draft not');
    }

    /** A step of every deploy: Catalog's catalogue in the kernel's outbox, forwarded to Access (ADR 0017). */
    #[Test]
    public function catalog_s_catalogue_goes_to_the_outbox_at_deploy(): void
    {
        [$kernel, $connection] = $this->deployed();
        $connection->executeStatement('DELETE FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]);

        $this->console($kernel, ['command' => 'archim:security:publish-catalogues']);

        $stored = $connection->fetchFirstColumn('SELECT body FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]);
        self::assertCount(1, $stored);
        $catalogue = json_decode((string) $stored[0], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($catalogue);
        JsonSchemaContract::assertMatches(__DIR__ . '/../../access-contract/schema/distributed/access.replace_permission_catalogue.json', $catalogue);
        self::assertSame('catalog', $catalogue['module']);
        self::assertSame(['catalog.view', 'catalog.edit', 'catalog.publish'], array_column($catalogue['permissions'], 'permission'));
    }

    #[Test]
    public function the_migrations_create_catalog_s_tables_where_they_have_not_run(): void
    {
        $kernel = new CatalogKernel();
        $kernel->boot();
        $connection = self::connection($kernel);
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $tables = self::tables();
        $connection->executeStatement('DROP TABLE IF EXISTS ' . implode(', ', $tables) . ' CASCADE');
        $connection->executeStatement("DELETE FROM doctrine_migration_versions WHERE version LIKE 'ArchIM%CatalogSymfonyBundle%'");

        // a later deployment: another process, so another kernel; Doctrine freezes a migration once it has run, and
        // never runs one twice in a process
        $this->console(new CatalogKernel(), ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);

        foreach ($tables as $table) {
            self::assertNotNull($connection->fetchOne('SELECT to_regclass(?)', [$table]), $table);
        }
    }

    /** @return list<string> the tables of the module's migration */
    private static function tables(): array
    {
        $tables = [];
        foreach (new CatalogAssembly()->schemaSql() as $statement) {
            if (preg_match('/^CREATE TABLE IF NOT EXISTS (\w+)/', trim($statement), $match) === 1) {
                $tables[] = $match[1];
            }
        }
        self::assertCount(9, $tables);

        return $tables;
    }

    /** @return array{CatalogKernel, Connection} a kernel whose deployment ran its migrations */
    private function deployed(): array
    {
        $kernel = new CatalogKernel();
        $kernel->boot();
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $this->console($kernel, ['command' => 'ecotone:migration:database:setup', '--initialize' => true]);

        return [$kernel, self::connection($kernel)];
    }

    private static function connection(CatalogKernel $kernel): Connection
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
    private function console(CatalogKernel $kernel, array $input): void
    {
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        self::assertSame(0, $application->run(new ArrayInput($input), $output), $output->fetch());
    }
}
