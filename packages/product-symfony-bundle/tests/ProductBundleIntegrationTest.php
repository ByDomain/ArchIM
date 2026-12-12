<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle;

use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Product\Infrastructure\Config\ProductConfig;
use ArchIM\Product\Infrastructure\Converter\DefinitionShape;
use ArchIM\Product\Infrastructure\ReadModel\DefinitionVersionsProjection;
use ArchIM\Product\Infrastructure\ReadModel\ProductRelationshipsProjection;
use ArchIM\Product\Product;
use ArchIM\Product\PublishedLanguage\Command\DefineDraft;
use ArchIM\Product\PublishedLanguage\Command\PublishVersion;
use ArchIM\Product\PublishedLanguage\Command\WithdrawDefinition;
use ArchIM\Product\PublishedLanguage\ProductDefinitionGateway;
use ArchIM\Product\UuidProductIdentifier;
use ArchIM\ProductSymfonyBundle\App\ProductKernel;
use ArchIM\SecuritySymfonyBundle\Ecotone\SecurityContext;
use ArchIM\Testing\JsonSchemaContract;
use ArchIM\Testing\Kernel\ExceptionHandlers;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

#[Group('integration')]
final class ProductBundleIntegrationTest extends TestCase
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
     * A definition published through the kernel is stored, projected and published, and its withdrawal waits on the
     * kernel's DBAL channel `product.housekeeping`, in the same transaction, for its relationships to end.
     */
    #[Test]
    public function a_definition_published_and_withdrawn_through_the_kernel_is_projected_published_and_cleaned_up_after(): void
    {
        [$kernel, $connection] = $this->deployed();
        $definitions = $kernel->getContainer()->get('test.service_container')->get(ProductDefinitionGateway::class);
        \assert($definitions instanceof ProductDefinitionGateway);
        $outbox = $this->waiting($connection, OutboxConfig::CHANNEL);
        $housekeeping = $this->waiting($connection, ProductConfig::HOUSEKEEPING);
        $id = UuidProductIdentifier::random();

        $definitions->defineDraft(new DefineDraft(self::pen($id), new \DateTimeImmutable('2026-12-12T10:00:00+00:00')));
        $definitions->publishVersion(new PublishVersion($id, new \DateTimeImmutable('2026-12-12T00:00:00+00:00'), new \DateTimeImmutable('2026-12-12T10:00:00+00:00')));

        self::assertNotFalse($connection->fetchOne('SELECT 1 FROM ' . DefinitionVersionsProjection::TABLE . ' WHERE product_id = ?', [(string) $id]), 'projected');
        self::assertSame($outbox + 1, $this->waiting($connection, OutboxConfig::CHANNEL), 'published through the outbox');

        $definitions->withdraw(new WithdrawDefinition($id, new \DateTimeImmutable('2027-01-01T00:00:00+00:00'), new \DateTimeImmutable('2026-12-12T11:00:00+00:00')));

        self::assertSame($housekeeping + 1, $this->waiting($connection, ProductConfig::HOUSEKEEPING));
    }

    /** A step of every deploy: Product's catalogue in the kernel's outbox, forwarded to Access (ADR 0017). */
    #[Test]
    public function product_s_catalogue_goes_to_the_outbox_at_deploy(): void
    {
        [$kernel, $connection] = $this->deployed();
        $connection->executeStatement('DELETE FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]);

        $this->console($kernel, ['command' => 'archim:security:publish-catalogues']);

        $stored = $connection->fetchFirstColumn('SELECT body FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]);
        self::assertCount(1, $stored);
        $catalogue = json_decode((string) $stored[0], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($catalogue);
        JsonSchemaContract::assertMatches(__DIR__ . '/../../access-contract/schema/distributed/access.replace_permission_catalogue.json', $catalogue);
        self::assertSame('product', $catalogue['module']);
        self::assertSame(['product.view', 'product.define', 'product.publish'], array_column($catalogue['permissions'], 'permission'));
    }

    #[Test]
    public function the_migrations_create_product_s_tables_where_they_have_not_run(): void
    {
        $kernel = new ProductKernel();
        $kernel->boot();
        $connection = self::connection($kernel);
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $connection->executeStatement('DROP TABLE IF EXISTS ' . DefinitionVersionsProjection::TABLE . ', ' . ProductRelationshipsProjection::TABLE . ' CASCADE');
        $connection->executeStatement("DELETE FROM doctrine_migration_versions WHERE version LIKE 'ArchIM%ProductSymfonyBundle%'");

        // a later deployment: another process, so another kernel; Doctrine freezes a migration once it has run, and
        // never runs one twice in a process
        $this->console(new ProductKernel(), ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);

        foreach ([DefinitionVersionsProjection::TABLE, ProductRelationshipsProjection::TABLE] as $table) {
            self::assertNotNull($connection->fetchOne('SELECT to_regclass(?)', [$table]), $table);
        }
    }

    /** @return array{ProductKernel, Connection} a kernel whose deployment ran its migrations */
    private function deployed(): array
    {
        $kernel = new ProductKernel();
        $kernel->boot();
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $this->console($kernel, ['command' => 'ecotone:migration:database:setup', '--initialize' => true]);

        return [$kernel, self::connection($kernel)];
    }

    private static function connection(ProductKernel $kernel): Connection
    {
        $connection = $kernel->getContainer()->get('test.service_container')->get('doctrine.dbal.default_connection');
        \assert($connection instanceof Connection);

        return $connection;
    }

    private function waiting(Connection $connection, string $channel): int
    {
        return (int) $connection->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [$channel]);
    }

    private static function pen(UuidProductIdentifier $id): Product
    {
        return DefinitionShape::toDefinition([
            'kind' => 'PRODUCT_TYPE',
            'id' => ['type' => 'UUID', 'value' => (string) $id],
            'name' => 'Pen P-100',
            'description' => 'A ballpoint pen',
            'metadata' => [],
            'applicability' => ['type' => 'alwaysTrue'],
            'trackingStrategy' => 'IDENTICAL',
            'preferredUnit' => ['symbol' => 'pcs', 'name' => 'pieces'],
            'features' => [],
        ]);
    }

    /** @param array<string, mixed> $input */
    private function console(ProductKernel $kernel, array $input): void
    {
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        self::assertSame(0, $application->run(new ArrayInput($input), $output), $output->fetch());
    }
}
