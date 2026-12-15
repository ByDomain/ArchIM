<?php

declare(strict_types=1);

namespace ArchIM\OrderingSymfonyBundle;

use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Ordering\Infrastructure\Config\OrderingConfig;
use ArchIM\Ordering\Infrastructure\OrderingAssembly;
use ArchIM\Ordering\Infrastructure\ReadModel\OrdersProjection;
use ArchIM\Ordering\PublishedLanguage\CreateOrder;
use ArchIM\Ordering\PublishedLanguage\OrderGateway;
use ArchIM\Ordering\PublishedLanguage\OrderId;
use ArchIM\Ordering\PublishedLanguage\PartyInOrder;
use ArchIM\Ordering\PublishedLanguage\PartySnapshot;
use ArchIM\Ordering\PublishedLanguage\RoleInOrder;
use ArchIM\OrderingSymfonyBundle\App\OrderingKernel;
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
 * Ordering's bundle in a kernel on PostgreSQL: its migrations, its catalogue sent to Access, and an order through the
 * kernel reaching the read model and the outbox.
 */
#[Group('integration')]
final class OrderingBundleIntegrationTest extends TestCase
{
    private ExceptionHandlers $exceptionHandlers;

    /**
     * The integration tests share one database: a message another test left on Ordering's channels would be handled
     * before this test's own (a run handles the oldest), so the channels start empty.
     */
    protected function setUp(): void
    {
        $this->exceptionHandlers = ExceptionHandlers::snapshot();
        $connection = DriverManager::getConnection(new DsnParser(['pgsql' => 'pdo_pgsql'])->parse(OrderingKernel::databaseDsn()));
        try {
            foreach ([OutboxConfig::durableChannelName(OrderingConfig::ASYNC_CHANNEL), OutboxConfig::CHANNEL] as $channel) {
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
     * An order placed and confirmed through the kernel: projected in the kernel's database, and, with no fulfiller of its
     * process in this deployment, its confirmation published through the outbox for the fulfiller in another.
     */
    #[Test]
    public function an_order_confirmed_through_the_kernel_is_projected_and_published_through_the_outbox(): void
    {
        [$kernel, $connection] = $this->deployed();
        $orders = $kernel->getContainer()->get('test.service_container')->get(OrderGateway::class);
        \assert($orders instanceof OrderGateway);
        $outbox = $this->waiting($connection, OutboxConfig::CHANNEL);
        $id = OrderId::random();

        $orders->createOrder(new CreateOrder($id, [], [PartyInOrder::of(PartySnapshot::of('52409130-f7d0-4a67-8aa0-04b615fff7d7', 'Acme'), RoleInOrder::of(RoleInOrder::ORDERER))], 'service-visit'));
        $orders->confirm($id);

        self::assertSame('confirmed', $connection->fetchOne('SELECT status FROM ' . OrdersProjection::TABLE . ' WHERE order_id = ?', [(string) $id]), 'projected');
        self::assertSame($outbox + 1, $this->waiting($connection, OutboxConfig::CHANNEL), 'published through the outbox');
    }

    /** A step of every deploy: Ordering's catalogue in the kernel's outbox, forwarded to Access (ADR 0017). */
    #[Test]
    public function ordering_s_catalogue_goes_to_the_outbox_at_deploy(): void
    {
        [$kernel, $connection] = $this->deployed();
        $connection->executeStatement('DELETE FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]);

        $this->console($kernel, ['command' => 'archim:security:publish-catalogues']);

        $stored = $connection->fetchFirstColumn('SELECT body FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]);
        self::assertCount(1, $stored);
        $catalogue = json_decode((string) $stored[0], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($catalogue);
        JsonSchemaContract::assertMatches(__DIR__ . '/../../access-contract/schema/distributed/access.replace_permission_catalogue.json', $catalogue);
        self::assertSame('ordering', $catalogue['module']);
        self::assertSame(['ordering.view', 'ordering.order'], array_column($catalogue['permissions'], 'permission'));
    }

    #[Test]
    public function the_migrations_create_ordering_s_table_where_they_have_not_run(): void
    {
        $kernel = new OrderingKernel();
        $kernel->boot();
        $connection = self::connection($kernel);
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $tables = self::tables();
        $connection->executeStatement('DROP TABLE IF EXISTS ' . implode(', ', $tables) . ' CASCADE');
        $connection->executeStatement("DELETE FROM doctrine_migration_versions WHERE version LIKE 'ArchIM%OrderingSymfonyBundle%'");

        // a later deployment: another process, so another kernel; Doctrine freezes a migration once it has run, and
        // never runs one twice in a process
        $this->console(new OrderingKernel(), ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);

        foreach ($tables as $table) {
            self::assertNotNull($connection->fetchOne('SELECT to_regclass(?)', [$table]), $table);
        }
    }

    /** @return list<string> the tables of the module's migration */
    private static function tables(): array
    {
        $tables = [];
        foreach (new OrderingAssembly()->schemaSql() as $statement) {
            if (preg_match('/^CREATE TABLE IF NOT EXISTS (\w+)/', trim($statement), $match) === 1) {
                $tables[] = $match[1];
            }
        }
        self::assertSame([OrdersProjection::TABLE], $tables);

        return $tables;
    }

    /** @return array{OrderingKernel, Connection} a kernel whose deployment ran its migrations */
    private function deployed(): array
    {
        $kernel = new OrderingKernel();
        $kernel->boot();
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $this->console($kernel, ['command' => 'ecotone:migration:database:setup', '--initialize' => true]);

        return [$kernel, self::connection($kernel)];
    }

    private static function connection(OrderingKernel $kernel): Connection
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
    private function console(OrderingKernel $kernel, array $input): void
    {
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        self::assertSame(0, $application->run(new ArrayInput($input), $output), $output->fetch());
    }
}
