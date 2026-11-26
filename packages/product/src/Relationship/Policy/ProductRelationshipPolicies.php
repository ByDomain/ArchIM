<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Relationship\Policy;

/** Ready-made sets of policies; a deployment configures its own `ProductRelationshipDefiningPolicy` service. */
final class ProductRelationshipPolicies
{
    /** The rules every customer needs: no self-links, defined products, no duplicates, no cycles. */
    public static function defaults(ProductRelationshipDefiningPolicy ...$customerRules): ProductRelationshipDefiningPolicy
    {
        return new AllPolicies(new NoSelfRelationship(), new BothProductsDefined(), new NoDuplicate(), new NoCycle(), ...$customerRules);
    }
}
