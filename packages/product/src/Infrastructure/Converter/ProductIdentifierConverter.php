<?php

declare(strict_types=1);

namespace ArchIM\Product\Infrastructure\Converter;

use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\TextualProductIdentifier;
use ArchIM\Product\UuidProductIdentifier;
use Ecotone\Messaging\Attribute\Converter;

/**
 * A product identifier as a value (`{type, value}`) and as an aggregate identifier (its string: the definition's
 * `#[Identifier]` and the event store's `_aggregate_id`).
 */
class ProductIdentifierConverter
{
    #[Converter]
    public function toAggregateIdentifier(ProductIdentifier $productIdentifier): string
    {
        return (string) $productIdentifier;
    }

    #[Converter]
    public function convertFrom(ProductIdentifier $productIdentifier): array
    {
        return [
            'type' => $productIdentifier->type(),
            'value' => (string) $productIdentifier,
        ];
    }

    #[Converter]
    public function convertTo(array $productIdentifier): ProductIdentifier
    {
        return match ($productIdentifier['type']) {
            UuidProductIdentifier::TYPE => UuidProductIdentifier::of($productIdentifier['value']),
            TextualProductIdentifier::TYPE => TextualProductIdentifier::of($productIdentifier['value']),
            default => throw new \InvalidArgumentException('Unable to convert product identifier type: ' . $productIdentifier['type']),
        };
    }
}
