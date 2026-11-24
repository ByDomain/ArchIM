<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Messaging\Attribute\Converter;

final class PartyIdConverter
{
    #[Converter]
    public function convertTo(string $value): PartyId
    {
        return PartyId::ofString($value);
    }

    #[Converter]
    public function convertFrom(PartyId $id): string
    {
        return (string) $id;
    }
}
