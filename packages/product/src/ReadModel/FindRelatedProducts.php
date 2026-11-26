<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\Relationship\ProductRelationshipType;

/** Relationships going out of `productId` (symmetric ones from either side), of `type` when given, valid at `at` (now when null). */
final readonly class FindRelatedProducts
{
    public function __construct(
        public ProductIdentifier $productId,
        public ?ProductRelationshipType $type = null,
        public ?\DateTimeImmutable $at = null,
    ) {}
}
