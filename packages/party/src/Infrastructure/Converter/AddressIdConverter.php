<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use Ecotone\Messaging\Attribute\Converter;

final class AddressIdConverter
{
    #[Converter]
    public function convertTo(string $value): AddressId
    {
        return AddressId::ofString($value);
    }

    #[Converter]
    public function convertFrom(AddressId $id): string
    {
        return (string) $id;
    }
}
