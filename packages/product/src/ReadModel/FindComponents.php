<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use ByDomain\ArchIM\Product\ProductIdentifier;

/** What `productId` consists of at `at` (now when null): its direct components, or down to the last level when `exploded`. */
final readonly class FindComponents
{
    public function __construct(
        public ProductIdentifier $productId,
        public bool $exploded = false,
        public ?\DateTimeImmutable $at = null,
    ) {}
}
