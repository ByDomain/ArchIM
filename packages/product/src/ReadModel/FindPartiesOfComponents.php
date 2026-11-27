<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\ProductIdentifier;

/**
 * The parties behind the components of `productId`, down to the last level, in `role` when given (for example the
 * manufacturers of a pen's components), at `at` (now when null). Components without such a link are left out.
 */
final readonly class FindPartiesOfComponents
{
    public function __construct(
        public ProductIdentifier $productId,
        public ?ProductPartyRole $role = null,
        public ?\DateTimeImmutable $at = null,
    ) {}
}
