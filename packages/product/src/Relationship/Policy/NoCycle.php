<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Relationship\Policy;

use ByDomain\ArchIM\Product\Relationship\ProductGraph;
use ByDomain\ArchIM\Product\Relationship\ProposedRelationship;

/** No chain of `CONSISTS_OF`, `UPGRADABLE_TO` or `REPLACED_BY` leads back to where it started. */
final readonly class NoCycle implements ProductRelationshipDefiningPolicy
{
    public function violationOf(ProposedRelationship $proposed, ProductGraph $graph): ?string
    {
        if (!$proposed->type->forbidsCycles() || !$graph->leadsTo($proposed->to, $proposed->from, $proposed->type, $proposed->validity)) {
            return null;
        }

        return \sprintf('%s %s %s would close a cycle', $proposed->from, $proposed->type->value, $proposed->to);
    }
}
