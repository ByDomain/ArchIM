<?php

declare(strict_types=1);

namespace ArchIM\Product\PublishedLanguage\Command;

use ArchIM\Product\PartyLink\ProductPartyRole;
use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\PublishedLanguage\PartyId;
use ArchIM\Product\PublishedLanguage\ProductPartyLinkId;
use ArchIM\Validity;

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
