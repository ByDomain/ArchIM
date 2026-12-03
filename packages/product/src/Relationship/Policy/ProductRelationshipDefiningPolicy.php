<?php

declare(strict_types=1);

namespace ArchIM\Product\Relationship\Policy;

use ArchIM\Product\Relationship\ProductGraph;
use ArchIM\Product\Relationship\ProposedRelationship;

/**
 * Decides whether a relationship may be defined. Policies are composed (`AllPolicies`) and configured per customer;
 * `ProductRelationshipPolicies::defaults()` holds the rules every customer needs.
 */
interface ProductRelationshipDefiningPolicy
{
    /** @return string|null why the relationship is not allowed, or null when it is */
    public function violationOf(ProposedRelationship $proposed, ProductGraph $graph): ?string;
}
