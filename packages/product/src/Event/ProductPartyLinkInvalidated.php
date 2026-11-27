<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Event;

use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductPartyLinkId;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The link holds no more after `validTo` (the business date); `invalidatedAt` is the date of the operation. */
#[NamedEvent(self::NAME)]
final readonly class ProductPartyLinkInvalidated
{
    public const string NAME = 'product.party_link_invalidated';

    public function __construct(
        public ProductPartyLinkId $linkId,
        public ProductIdentifier $product,
        public ProductPartyRole $role,
        public PartyId $party,
        public \DateTimeImmutable $validTo,
        public \DateTimeImmutable $invalidatedAt,
    ) {}
}
