<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\Converter;

use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\TextualProductIdentifier;
use ByDomain\ArchIM\Product\UuidProductIdentifier;
use Ecotone\Messaging\Attribute\Converter;

class ProductIdentifierConverter
{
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
