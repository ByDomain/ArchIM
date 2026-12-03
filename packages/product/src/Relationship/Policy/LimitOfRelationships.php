<?php

declare(strict_types=1);

namespace ArchIM\Product\Relationship\Policy;

use ArchIM\Product\Relationship\ProductGraph;
use ArchIM\Product\Relationship\ProductRelationshipType;
use ArchIM\Product\Relationship\ProposedRelationship;
use Assert\Assertion;

/** At most `limit` relationships of `type` out of one product at a time, for example complements per product. */
final readonly class LimitOfRelationships implements ProductRelationshipDefiningPolicy
{
    public function __construct(
        private ProductRelationshipType $type,
        private int $limit,
    ) {
        Assertion::greaterOrEqualThan($limit, 1, 'The limit must be at least 1');
    }

    public function violationOf(ProposedRelationship $proposed, ProductGraph $graph): ?string
    {
        if ($proposed->type !== $this->type || $graph->outgoing($proposed->from, $this->type, $proposed->validity) < $this->limit) {
            return null;
        }

        return \sprintf('%s already has %d %s relationships', $proposed->from, $this->limit, $this->type->value);
    }
}
