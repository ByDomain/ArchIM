<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Event;

use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductPartyLinkId;
use ByDomain\ArchIM\Validity;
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
