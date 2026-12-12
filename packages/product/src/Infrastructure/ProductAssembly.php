<?php

declare(strict_types=1);

namespace ArchIM\Product\Infrastructure;

use ArchIM\Messaging\Assembly\ModuleAssembly;
use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\Product\Infrastructure\Config\ProductConfig;
use ArchIM\Product\Infrastructure\PublicEvent\ProductHistory;
use ArchIM\Product\Infrastructure\ReadModel\DbalProductGraph;
use ArchIM\Product\Infrastructure\ReadModel\DefinitionVersionsProjection;
use ArchIM\Product\Infrastructure\ReadModel\ProductRelationshipsProjection;
use ArchIM\Product\Relationship\Policy\ProductRelationshipDefiningPolicy;
use ArchIM\Product\Relationship\Policy\ProductRelationshipPolicies;
use ArchIM\Product\Relationship\ProductGraph;
use Interop\Queue\ConnectionFactory;

/**
 * Product in a deployment (ADR 0024): its namespace, its ports with their defaults (the rules every customer needs for
 * relationships, `ProductRelationshipPolicies::defaults()`, against the graph of Product's read models), its internal
 * channel `product.housekeeping`, its migration and its history (ADR 0010).
 */
final class ProductAssembly implements ModuleAssembly
{
    public const string NAME = 'product';

    public function name(): string
    {
        return self::NAME;
    }

    public function namespaces(): array
    {
        return ['ArchIM\Product'];
    }

    public function ports(): array
    {
        return [
            ProductRelationshipDefiningPolicy::class => ProductRelationshipDefiningPolicy::class,
            ProductGraph::class => ProductGraph::class,
        ];
    }

    public function port(string $id, ConnectionFactory $connectionFactory): object
    {
        return match ($id) {
            ProductRelationshipDefiningPolicy::class => ProductRelationshipPolicies::defaults(),
            ProductGraph::class => new DbalProductGraph($connectionFactory),
            default => throw new \InvalidArgumentException(\sprintf('Product has no port %s', $id)),
        };
    }

    public function extensionObjects(): array
    {
        return ProductConfig::extensionObjects();
    }

    /**
     * The read models the defining policies read in a command's transaction, before their projections may have run:
     * the published versions and the relationships.
     */
    public function schemaSql(): array
    {
        return [...DefinitionVersionsProjection::schemaSql(), ...ProductRelationshipsProjection::schemaSql()];
    }

    public function republishableHistory(): RepublishableHistory
    {
        return ProductHistory::republishable();
    }
}
