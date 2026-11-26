<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage\Command;

use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ByDomain\ArchIM\Product\Relationship\ProductRelationshipType;
use ByDomain\ArchIM\Quantity\Quantity;
use ByDomain\ArchIM\Validity;

/**
 * Defines `from TYPE to` for `validity` (both ends inclusive). `CONSISTS_OF` needs the quantity of the component in one
 * assembly; no other type has a quantity. Allowed by the configured `ProductRelationshipDefiningPolicy`.
 */
final readonly class AddProductRelationship
{
    public Validity $validity;

    public function __construct(
        public ProductRelationshipId $relationshipId,
        public ProductIdentifier $from,
        public ProductRelationshipType $type,
        public ProductIdentifier $to,
        public \DateTimeImmutable $addedAt,
        public ?Quantity $quantity = null,
        ?Validity $validity = null,
    ) {
        $this->validity = $validity ?? Validity::always();
    }
}
