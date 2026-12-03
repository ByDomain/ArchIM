<?php

declare(strict_types=1);

namespace ArchIM\Product\ReadModel;

use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\Relationship\ProductRelationshipType;

/** Relationships going out of `productId` (symmetric ones from either side), of `type` when given, valid at `at` (now when null). */
final readonly class FindRelatedProducts
{
    public function __construct(
        public ProductIdentifier $productId,
        public ?ProductRelationshipType $type = null,
        public ?\DateTimeImmutable $at = null,
    ) {}
}
