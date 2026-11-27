<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PartyLink\Policy;

use ByDomain\ArchIM\Product\PartyLink\ProductPartyLinkGraph;
use ByDomain\ArchIM\Product\PartyLink\ProposedProductPartyLink;

/**
 * Decides whether a product–party link may be defined. Policies are composed (`AllLinkPolicies`) and configured per
 * customer; `ProductPartyLinkPolicies::defaults()` holds the rules every customer needs.
 */
interface ProductPartyLinkDefiningPolicy
{
    /** @return string|null why the link is not allowed, or null when it is */
    public function violationOf(ProposedProductPartyLink $proposed, ProductPartyLinkGraph $graph): ?string;
}
