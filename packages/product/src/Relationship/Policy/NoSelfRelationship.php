<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Relationship\Policy;

use ByDomain\ArchIM\Product\Relationship\ProductGraph;
use ByDomain\ArchIM\Product\Relationship\ProposedRelationship;

final readonly class NoSelfRelationship implements ProductRelationshipDefiningPolicy
{
    public function violationOf(ProposedRelationship $proposed, ProductGraph $graph): ?string
    {
        return (string) $proposed->from === (string) $proposed->to ? \sprintf('A product cannot be related to itself (%s)', $proposed->from) : null;
    }
}
