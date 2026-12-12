<?php

declare(strict_types=1);

namespace ArchIM\Product\Infrastructure;

use ArchIM\Product\Infrastructure\ReadModel\DbalProductGraph;
use ArchIM\Product\Relationship\Policy\AllPolicies;
use ArchIM\Product\Relationship\Policy\ProductRelationshipDefiningPolicy;
use ArchIM\Product\Relationship\ProductGraph;
use Enqueue\Dbal\DbalConnectionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProductAssemblyTest extends TestCase
{
    /** @return iterable<string, array{string, class-string, class-string}> */
    public static function ports(): iterable
    {
        yield 'relationship policy: the rules every customer needs' => [ProductRelationshipDefiningPolicy::class, ProductRelationshipDefiningPolicy::class, AllPolicies::class];
        yield 'graph of the read models' => [ProductGraph::class, ProductGraph::class, DbalProductGraph::class];
    }

    /**
     * @param class-string $interface
     * @param class-string $default
     */
    #[Test]
    #[DataProvider('ports')]
    public function a_port_has_a_default_under_its_service_id(string $id, string $interface, string $default): void
    {
        $assembly = new ProductAssembly();

        self::assertSame($interface, $assembly->ports()[$id] ?? null);
        self::assertSame($default, $assembly->port($id, self::connectionFactory())::class);
    }

    #[Test]
    public function the_ports_are_those_listed(): void
    {
        self::assertSame([ProductRelationshipDefiningPolicy::class, ProductGraph::class], array_keys(new ProductAssembly()->ports()));
    }

    #[Test]
    public function a_service_id_that_is_not_a_port_has_no_default(): void
    {
        $this->expectExceptionMessage('Product has no port ' . DbalProductGraph::class);

        new ProductAssembly()->port(DbalProductGraph::class, self::connectionFactory());
    }

    #[Test]
    public function the_module_is_reached_at_its_name_and_resolved_from_its_namespace(): void
    {
        $assembly = new ProductAssembly();

        self::assertSame('product', $assembly->name());
        self::assertSame(['ArchIM\Product'], $assembly->namespaces());
    }

    #[Test]
    public function its_migration_creates_the_read_models_the_policies_read(): void
    {
        $tables = array_map(static fn(string $statement): string => preg_match('/^CREATE TABLE IF NOT EXISTS (\w+)/', trim($statement), $match) === 1 ? $match[1] : '', new ProductAssembly()->schemaSql());

        self::assertSame([ReadModel\DefinitionVersionsProjection::TABLE, ReadModel\ProductRelationshipsProjection::TABLE], array_values(array_filter($tables)));
    }

    /** Every statement of each read model, its indexes too: the policies query them on every relationship. */
    #[Test]
    public function its_migration_has_every_statement_of_the_read_models(): void
    {
        self::assertSame(
            [...ReadModel\DefinitionVersionsProjection::schemaSql(), ...ReadModel\ProductRelationshipsProjection::schemaSql()],
            new ProductAssembly()->schemaSql(),
        );
    }

    private static function connectionFactory(): DbalConnectionFactory
    {
        return new DbalConnectionFactory('pgsql://archim:archim@localhost:1/none');
    }
}
