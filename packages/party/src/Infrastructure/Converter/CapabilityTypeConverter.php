<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure\Converter;

use ArchIM\Party\Capability\CapabilityType;
use Ecotone\Messaging\Attribute\Converter;

final class CapabilityTypeConverter
{
    #[Converter]
    public function convertTo(string $value): CapabilityType
    {
        return CapabilityType::of($value);
    }

    #[Converter]
    public function convertFrom(CapabilityType $type): string
    {
        return $type->asString();
    }
}
