<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PartyLink\Policy;

use ByDomain\ArchIM\Product\PartyLink\ProductPartyLinkGraph;
use ByDomain\ArchIM\Product\PartyLink\ProposedProductPartyLink;

/**
 * The party is registered in Party, as far as Product knows from Party's public events. Only its existence is checked:
 * the role of the link is Product's vocabulary, not a role of the party. A party registered a moment ago may not be
 * known yet; the caller retries (ADR 0005).
 */
final readonly class PartyKnown implements ProductPartyLinkDefiningPolicy
{
    public function violationOf(ProposedProductPartyLink $proposed, ProductPartyLinkGraph $graph): ?string
    {
        if ($graph->isPartyKnown($proposed->party)) {
            return null;
        }

        return \sprintf('Party %s is not known (yet) from Party\'s public events', $proposed->party);
    }
}
