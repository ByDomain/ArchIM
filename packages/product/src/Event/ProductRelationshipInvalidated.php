<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Event;

use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ByDomain\ArchIM\Product\Relationship\ProductRelationshipType;
use Ecotone\Modelling\Attribute\NamedEvent;

/** The relationship holds no more after `validTo` (the business date); `invalidatedAt` is the date of the operation. */
#[NamedEvent(self::NAME)]
final readonly class ProductRelationshipInvalidated
{
    public const string NAME = 'product.relationship_invalidated';

    public function __construct(
        public ProductRelationshipId $relationshipId,
        public ProductIdentifier $from,
        public ProductIdentifier $to,
        public ProductRelationshipType $type,
        public \DateTimeImmutable $validTo,
        public \DateTimeImmutable $invalidatedAt,
    ) {}
}
