<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PartyLink\Policy;

/** Ready-made sets of policies; a deployment configures its own `ProductPartyLinkDefiningPolicy` service. */
final class ProductPartyLinkPolicies
{
    /** The rules every customer needs: a published product, a party known from Party, no duplicates. */
    public static function defaults(ProductPartyLinkDefiningPolicy ...$customerRules): ProductPartyLinkDefiningPolicy
    {
        return new AllLinkPolicies(new ProductPublished(), new PartyKnown(), new NoDuplicateLink(), ...$customerRules);
    }
}
