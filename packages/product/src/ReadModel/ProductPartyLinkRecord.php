<?php

declare(strict_types=1);

namespace ArchIM\Product\ReadModel;

use ArchIM\Product\PartyLink\ProductPartyRole;
use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\PublishedLanguage\PartyId;
use ArchIM\Product\PublishedLanguage\ProductPartyLinkId;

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
