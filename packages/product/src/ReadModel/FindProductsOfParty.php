<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\PublishedLanguage\PartyId;

/** The products `party` stands behind, in `role` when given, at `at` (now when null). */
final readonly class FindProductsOfParty
{
    public function __construct(
        public PartyId $party,
        public ?ProductPartyRole $role = null,
        public ?\DateTimeImmutable $at = null,
    ) {}
}
