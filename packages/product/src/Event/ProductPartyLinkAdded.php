<?php

declare(strict_types=1);

namespace ArchIM\Product\Event;

use ArchIM\Product\PartyLink\ProductPartyRole;
use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\PublishedLanguage\PartyId;
use ArchIM\Product\PublishedLanguage\ProductPartyLinkId;
use ArchIM\Validity;
use Ecotone\Modelling\Attribute\NamedEvent;

/** `party` is the `role` of `product` for `validity` (both ends inclusive). */
#[NamedEvent(self::NAME)]
final readonly class ProductPartyLinkAdded
{
    public const string NAME = 'product.party_link_added';

    public function __construct(
        public ProductPartyLinkId $linkId,
        public ProductIdentifier $product,
        public ProductPartyRole $role,
        public PartyId $party,
        public Validity $validity,
        public \DateTimeImmutable $addedAt,
    ) {}
}
