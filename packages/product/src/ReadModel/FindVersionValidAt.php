<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use ByDomain\ArchIM\Product\ProductIdentifier;

/** The version of the definition valid at `at` (now when null). */
final readonly class FindVersionValidAt
{
    public function __construct(
        public ProductIdentifier $productId,
        public ?\DateTimeImmutable $at = null,
    ) {}
}
