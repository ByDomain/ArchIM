<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Relationship\Policy;

use ByDomain\ArchIM\Product\Relationship\ProductGraph;
use ByDomain\ArchIM\Product\Relationship\ProposedRelationship;

/** Allows a relationship when every policy allows it; reports the first violation. */
final readonly class AllPolicies implements ProductRelationshipDefiningPolicy
{
    /** @var list<ProductRelationshipDefiningPolicy> */
    private array $policies;

    public function __construct(ProductRelationshipDefiningPolicy ...$policies)
    {
        $this->policies = array_values($policies);
    }

    public function violationOf(ProposedRelationship $proposed, ProductGraph $graph): ?string
    {
        foreach ($this->policies as $policy) {
            $violation = $policy->violationOf($proposed, $graph);
            if ($violation !== null) {
                return $violation;
            }
        }

        return null;
    }
}
