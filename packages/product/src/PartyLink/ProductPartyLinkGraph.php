<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PartyLink;

use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Validity;

/**
 * What the defining policies of product–party links need to know. In a deployment it reads Product's read models,
 * written in the command's transaction, and Product's own record of the parties Party registered, fed asynchronously by
 * Party's public events: a party registered a moment ago may not be known yet (ADR 0005).
 */
interface ProductPartyLinkGraph
{
    /** The product's definition is published for some time within `validity` (as `ProductGraph::isPublishedDuring`). */
    public function isProductPublishedDuring(ProductIdentifier $product, Validity $validity): bool;

    /** Party has published the registration of the party, and Product has received it. */
    public function isPartyKnown(PartyId $party): bool;

    /** Links of `party` as `role` of `product` whose validity overlaps `validity`. */
    public function overlapping(ProductIdentifier $product, ProductPartyRole $role, PartyId $party, Validity $validity): int;

    /** Links of any party as `role` of `product` whose validity overlaps `validity`. */
    public function inRole(ProductIdentifier $product, ProductPartyRole $role, Validity $validity): int;
}
