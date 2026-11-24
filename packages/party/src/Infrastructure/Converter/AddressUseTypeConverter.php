<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\Address\AddressUseType;
use Ecotone\Messaging\Attribute\Converter;

final class AddressUseTypeConverter
{
    #[Converter]
    public function convertTo(string $value): AddressUseType
    {
        return AddressUseType::from($value);
    }

    #[Converter]
    public function convertFrom(AddressUseType $useType): string
    {
        return $useType->value;
    }
}
