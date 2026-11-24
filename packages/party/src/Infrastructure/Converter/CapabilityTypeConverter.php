<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\Capability\CapabilityType;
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
