<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Relationship\Policy;

use ByDomain\ArchIM\Product\Relationship\ProductGraph;
use ByDomain\ArchIM\Product\Relationship\ProposedRelationship;

/**
 * Both products are published for some time within the relationship's validity: a draft is not enough, and a
 * relationship lying wholly before a definition's first version or after its withdrawal is rejected. A definition
 * withdrawn from a future date still takes relationships that start before then.
 */
final readonly class BothProductsDefined implements ProductRelationshipDefiningPolicy
{
    public function violationOf(ProposedRelationship $proposed, ProductGraph $graph): ?string
    {
        foreach ([$proposed->from, $proposed->to] as $product) {
            if (!$graph->isPublishedDuring($product, $proposed->validity)) {
                return \sprintf('Product %s has no definition published during the relationship', $product);
            }
        }

        return null;
    }
}
