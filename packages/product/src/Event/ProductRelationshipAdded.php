<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Event;

use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ByDomain\ArchIM\Product\Relationship\ProductRelationshipType;
use ByDomain\ArchIM\Quantity\Quantity;
use ByDomain\ArchIM\Validity;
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
