<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle\App;

use ArchIM\ProductAttribution\Policy\ProductPartyLinkDefiningPolicy;
use ArchIM\ProductAttribution\ProductPartyLinkGraph;
use ArchIM\ProductAttribution\ProposedProductPartyLink;

/** An application's own rules for links between products and parties: any link is allowed. */
final class AnyLink implements ProductPartyLinkDefiningPolicy
{
    public function violationOf(ProposedProductPartyLink $proposed, ProductPartyLinkGraph $graph): ?string
    {
        return null;
    }
}
