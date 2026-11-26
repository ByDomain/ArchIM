<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use ByDomain\ArchIM\Product\ProductIdentifier;

/** Which assemblies use `productId` at `at` (now when null): directly, or up to the top assemblies when `transitive`. */
final readonly class FindWhereUsed
{
    public function __construct(
        public ProductIdentifier $productId,
        public bool $transitive = false,
        public ?\DateTimeImmutable $at = null,
    ) {}
}
