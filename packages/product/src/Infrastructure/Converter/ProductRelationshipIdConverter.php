<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\Converter;

use ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use Ecotone\Messaging\Attribute\Converter;

/** The relationship's aggregate identifier in the event store metadata (`_aggregate_id`). */
final class ProductRelationshipIdConverter
{
    #[Converter]
    public function convertTo(string|\Stringable $value): ProductRelationshipId
    {
        return ProductRelationshipId::ofString((string) $value);
    }

    #[Converter]
    public function convertFrom(ProductRelationshipId $id): string
    {
        return (string) $id;
    }
}
