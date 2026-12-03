<?php

declare(strict_types=1);

namespace ArchIM\Product\Event;

use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ArchIM\Product\Relationship\ProductRelationshipType;
use ArchIM\Quantity\Quantity;
use ArchIM\Validity;
use Ecotone\Modelling\Attribute\NamedEvent;

/** `from TYPE to`, valid for `validity` (both ends inclusive); a composition carries the quantity of the component. */
#[NamedEvent(self::NAME)]
final readonly class ProductRelationshipAdded
{
    public const string NAME = 'product.relationship_added';

    public function __construct(
        public ProductRelationshipId $relationshipId,
        public ProductIdentifier $from,
        public ProductIdentifier $to,
        public ProductRelationshipType $type,
        public ?Quantity $quantity,
        public Validity $validity,
        public \DateTimeImmutable $addedAt,
    ) {}
}
