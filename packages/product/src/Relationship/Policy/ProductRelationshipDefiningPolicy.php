<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Relationship\Policy;

use ByDomain\ArchIM\Product\Relationship\ProductGraph;
use ByDomain\ArchIM\Product\Relationship\ProposedRelationship;

/**
 * Decides whether a relationship may be defined. Policies are composed (`AllPolicies`) and configured per customer;
 * `ProductRelationshipPolicies::defaults()` holds the rules every customer needs.
 */
interface ProductRelationshipDefiningPolicy
{
    /** @return string|null why the relationship is not allowed, or null when it is */
    public function violationOf(ProposedRelationship $proposed, ProductGraph $graph): ?string;
}
