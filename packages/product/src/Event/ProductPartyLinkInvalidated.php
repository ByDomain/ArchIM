<?php

declare(strict_types=1);

namespace ArchIM\Product\Event;

use ArchIM\Product\PartyLink\ProductPartyRole;
use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\PublishedLanguage\PartyId;
use ArchIM\Product\PublishedLanguage\ProductPartyLinkId;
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
