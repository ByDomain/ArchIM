<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\Converter;

use ByDomain\ArchIM\Product\PublishedLanguage\ProductPartyLinkId;
use Ecotone\Messaging\Attribute\Converter;

/** The product–party link's aggregate identifier in the event store metadata (`_aggregate_id`). */
final class ProductPartyLinkIdConverter
{
    #[Converter]
    public function convertTo(string|\Stringable $value): ProductPartyLinkId
    {
        return ProductPartyLinkId::ofString((string) $value);
    }

    #[Converter]
    public function convertFrom(ProductPartyLinkId $id): string
    {
        return (string) $id;
    }
}
