<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\ProductIdentifier;

/** The parties behind `productId`, in `role` when given, at `at` (now when null). */
final readonly class FindPartiesOfProduct
{
    public function __construct(
        public ProductIdentifier $productId,
        public ?ProductPartyRole $role = null,
        public ?\DateTimeImmutable $at = null,
    ) {}
}
