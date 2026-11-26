<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Relationship\Policy;

use ByDomain\ArchIM\Product\Relationship\ProductGraph;
use ByDomain\ArchIM\Product\Relationship\ProposedRelationship;

/** The same relationship is not defined twice for overlapping periods (a change of quantity is a new period). */
final readonly class NoDuplicate implements ProductRelationshipDefiningPolicy
{
    public function violationOf(ProposedRelationship $proposed, ProductGraph $graph): ?string
    {
        if ($graph->overlapping($proposed->from, $proposed->to, $proposed->type, $proposed->validity) === 0) {
            return null;
        }

        return \sprintf('%s %s %s is already defined for an overlapping period', $proposed->from, $proposed->type->value, $proposed->to);
    }
}
