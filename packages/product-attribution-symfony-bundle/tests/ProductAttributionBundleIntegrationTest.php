<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle;

use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\ProductAttribution\Infrastructure\ProductAttributionAssembly;
use ArchIM\ProductAttribution\Infrastructure\ReadModel\ProductPartyLinksProjection;
use ArchIM\ProductAttribution\ProductPartyRole;
use ArchIM\ProductAttribution\PublishedLanguage\Command\AddProductPartyLink;
use ArchIM\ProductAttribution\PublishedLanguage\PartyId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductId;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkGateway;
use ArchIM\ProductAttribution\PublishedLanguage\ProductPartyLinkId;
use ArchIM\ProductAttributionSymfonyBundle\App\OwnersTell;
use ArchIM\ProductAttributionSymfonyBundle\App\ProductAttributionKernel;
use ArchIM\SecuritySymfonyBundle\Ecotone\SecurityContext;
use ArchIM\Testing\JsonSchemaContract;
use ArchIM\Testing\Kernel\ExceptionHandlers;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

#[Group('integration')]
final class ProductAttributionBundleIntegrationTest extends TestCase
{
    private ExceptionHandlers $exceptionHandlers;

    protected function setUp(): void
    {
        $this->exceptionHandlers = ExceptionHandlers::snapshot();
    }

    protected function tearDown(): void
    {
        $this->exceptionHandlers->restore();
    }

    /**
     * Party's and Product's public events received on the kernel's DBAL channels, then a link through the kernel:
     * allowed against those records, projected, and published through the outbox.
     */
    #[Test]
    public function a_link_of_a_product_and_a_party_the_kernel_was_told_of_is_projected_and_published(): void
    {
        [$kernel, $connection] = $this->deployed();
        $links = $kernel->getContainer()->get('test.service_container')->get(ProductPartyLinkGateway::class);
        \assert($links instanceof ProductPartyLinkGateway);
        $outbox = $this->waiting($connection, OutboxConfig::CHANNEL);
        $party = Uuid::uuid4()->toString();
        $product = Uuid::uuid4()->toString();
        OwnersTell::organizationRegistered($kernel, $party);
        OwnersTell::productTypePublished($kernel, ProductId::UUID, $product, '2026-12-01T00:00:00.000000+00:00');
        $id = ProductPartyLinkId::random();

        $links->add(new AddProductPartyLink($id, ProductId::of(ProductId::UUID, $product), ProductPartyRole::manufacturer(), PartyId::ofString($party), new \DateTimeImmutable('2026-12-12T10:00:00+00:00')));

        self::assertSame($party, $connection->fetchOne('SELECT party_id FROM ' . ProductPartyLinksProjection::TABLE . ' WHERE link_id = ?', [(string) $id]), 'projected');
        self::assertSame($outbox + 1, $this->waiting($connection, OutboxConfig::CHANNEL), 'published through the outbox');
    }

    /** A step of every deploy: Product attribution's catalogue in the kernel's outbox, forwarded to Access (ADR 0017). */
    #[Test]
    public function product_attribution_s_catalogue_goes_to_the_outbox_at_deploy(): void
    {
        [$kernel, $connection] = $this->deployed();
        $connection->executeStatement('DELETE FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]);

        $this->console($kernel, ['command' => 'archim:security:publish-catalogues']);

        $stored = $connection->fetchFirstColumn('SELECT body FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]);
        self::assertCount(1, $stored);
        $catalogue = json_decode((string) $stored[0], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($catalogue);
        JsonSchemaContract::assertMatches(__DIR__ . '/../../access-contract/schema/distributed/access.replace_permission_catalogue.json', $catalogue);
        self::assertSame('product-attribution', $catalogue['module']);
        self::assertSame(['product-attribution.view', 'product-attribution.link'], array_column($catalogue['permissions'], 'permission'));
    }

    #[Test]
    public function the_migrations_create_product_attribution_s_tables_where_they_have_not_run(): void
    {
        $kernel = new ProductAttributionKernel();
        $kernel->boot();
        $connection = self::connection($kernel);
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $tables = self::tables();
        $connection->executeStatement('DROP TABLE IF EXISTS ' . implode(', ', $tables) . ' CASCADE');
        $connection->executeStatement("DELETE FROM doctrine_migration_versions WHERE version LIKE 'ArchIM%ProductAttributionSymfonyBundle%'");

        // a later deployment: another process, so another kernel; Doctrine freezes a migration once it has run, and
        // never runs one twice in a process
        $this->console(new ProductAttributionKernel(), ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);

        foreach ($tables as $table) {
            self::assertNotNull($connection->fetchOne('SELECT to_regclass(?)', [$table]), $table);
        }
    }

    /** @return list<string> the tables of the module's migration */
    private static function tables(): array
    {
        $tables = [];
        foreach (new ProductAttributionAssembly()->schemaSql() as $statement) {
            if (preg_match('/^CREATE TABLE IF NOT EXISTS (\w+)/', trim($statement), $match) === 1) {
                $tables[] = $match[1];
            }
        }
        self::assertCount(4, $tables);

        return $tables;
    }

    /** @return array{ProductAttributionKernel, Connection} a kernel whose deployment ran its migrations */
    private function deployed(): array
    {
        $kernel = new ProductAttributionKernel();
        $kernel->boot();
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $this->console($kernel, ['command' => 'ecotone:migration:database:setup', '--initialize' => true]);

        return [$kernel, self::connection($kernel)];
    }

    private static function connection(ProductAttributionKernel $kernel): Connection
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
    private function console(ProductAttributionKernel $kernel, array $input): void
    {
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        self::assertSame(0, $application->run(new ArrayInput($input), $output), $output->fetch());
    }
}
