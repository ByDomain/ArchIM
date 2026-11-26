<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage\Command;

use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/**
 * The relationship holds no more after `validTo` (a business date, inclusive). An invalidation only shortens the
 * validity: a `validTo` before its start or not before its current end changes nothing, so repeating it is harmless.
 */
final readonly class InvalidateProductRelationship
{
    public function __construct(
        #[TargetIdentifier]
        public ProductRelationshipId $relationshipId,
        public \DateTimeImmutable $validTo,
        public \DateTimeImmutable $invalidatedAt,
    ) {}
}
