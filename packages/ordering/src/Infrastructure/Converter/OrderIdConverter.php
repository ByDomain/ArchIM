<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Infrastructure\Converter;

use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;
use Ecotone\Messaging\Attribute\Converter;

/** The aggregate identifier in the event store metadata (`_aggregate_id`). */
final class OrderIdConverter
{
    #[Converter]
    public function convertTo(string $value): OrderId
    {
        return OrderId::ofString($value);
    }

    #[Converter]
    public function convertFrom(OrderId $id): string
    {
        return (string) $id;
    }
}
