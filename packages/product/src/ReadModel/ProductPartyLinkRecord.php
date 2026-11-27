<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductPartyLinkId;

/** `party` is the `role` of `product`, valid from `validFrom` to `validTo` (both inclusive, null is open). */
final readonly class ProductPartyLinkRecord
{
    public function __construct(
        public ProductPartyLinkId $linkId,
        public ProductIdentifier $product,
        public ProductPartyRole $role,
        public PartyId $party,
        public ?\DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
    ) {}
}
