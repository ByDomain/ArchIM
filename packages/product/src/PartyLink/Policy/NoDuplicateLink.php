<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PartyLink\Policy;

use ByDomain\ArchIM\Product\PartyLink\ProductPartyLinkGraph;
use ByDomain\ArchIM\Product\PartyLink\ProposedProductPartyLink;

/** The same party is not linked in the same role to the same product twice for overlapping periods. */
final readonly class NoDuplicateLink implements ProductPartyLinkDefiningPolicy
{
    public function violationOf(ProposedProductPartyLink $proposed, ProductPartyLinkGraph $graph): ?string
    {
        if ($graph->overlapping($proposed->product, $proposed->role, $proposed->party, $proposed->validity) === 0) {
            return null;
        }

        return \sprintf('Party %s is already the %s of %s for an overlapping period', $proposed->party, $proposed->role, $proposed->product);
    }
}
