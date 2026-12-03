<?php

declare(strict_types=1);

namespace ArchIM\Product\ReadModel;

use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ArchIM\Product\Relationship\ProductRelationshipType;
use ArchIM\Quantity\Quantity;

/** `from TYPE to`, valid from `validFrom` to `validTo` (both inclusive, null is open). */
final readonly class ProductRelationshipRecord
{
    public function __construct(
        public ProductRelationshipId $relationshipId,
        public ProductIdentifier $from,
        public ProductRelationshipType $type,
        public ProductIdentifier $to,
        public ?Quantity $quantity,
        public ?\DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
    ) {}
}
