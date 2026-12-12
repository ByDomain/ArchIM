<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\App;

use ArchIM\Product\Relationship\Policy\ProductRelationshipDefiningPolicy;
use ArchIM\Product\Relationship\ProductGraph;
use ArchIM\Product\Relationship\ProposedRelationship;

/** An application's own rules for relationships between products: any relationship is allowed. */
final class AnyRelationship implements ProductRelationshipDefiningPolicy
{
    public function violationOf(ProposedRelationship $proposed, ProductGraph $graph): ?string
    {
        return null;
    }
}
