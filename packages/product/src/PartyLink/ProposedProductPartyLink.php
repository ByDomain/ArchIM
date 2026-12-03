<?php

declare(strict_types=1);

namespace ArchIM\Product\PartyLink;

use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\PublishedLanguage\PartyId;
use ArchIM\Validity;

/** A link asked for, before the defining policies allow it: `party` is the `role` of `product` during `validity`. */
final readonly class ProposedProductPartyLink
{
    public function __construct(
        public ProductIdentifier $product,
        public ProductPartyRole $role,
        public PartyId $party,
        public Validity $validity,
    ) {}
}
