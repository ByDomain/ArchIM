<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PartyLink\Policy;

use ByDomain\ArchIM\Product\PartyLink\ProductPartyLinkGraph;
use ByDomain\ArchIM\Product\PartyLink\ProposedProductPartyLink;

/** The product is published for some time within the link's validity: a draft is not enough (as for relationships). */
final readonly class ProductPublished implements ProductPartyLinkDefiningPolicy
{
    public function violationOf(ProposedProductPartyLink $proposed, ProductPartyLinkGraph $graph): ?string
    {
        if ($graph->isProductPublishedDuring($proposed->product, $proposed->validity)) {
            return null;
        }

        return \sprintf('Product %s has no definition published during the link', $proposed->product);
    }
}
