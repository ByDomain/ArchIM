<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage\Command;

use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductPartyLinkId;
use ByDomain\ArchIM\Validity;

/**
 * `party` is the `role` of `product` (its manufacturer, brand owner, importer, …) for `validity` (both ends inclusive).
 * Allowed by the configured `ProductPartyLinkDefiningPolicy`.
 */
final readonly class AddProductPartyLink
{
    public Validity $validity;

    public function __construct(
        public ProductPartyLinkId $linkId,
        public ProductIdentifier $product,
        public ProductPartyRole $role,
        public PartyId $party,
        public \DateTimeImmutable $addedAt,
        ?Validity $validity = null,
    ) {
        $this->validity = $validity ?? Validity::always();
    }
}
