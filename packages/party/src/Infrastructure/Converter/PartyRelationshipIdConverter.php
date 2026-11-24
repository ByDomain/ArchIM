<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use Ecotone\Messaging\Attribute\Converter;

final class PartyRelationshipIdConverter
{
    #[Converter]
    public function convertTo(string|\Stringable $value): PartyRelationshipId
    {
        return PartyRelationshipId::ofString((string) $value);
    }

    #[Converter]
    public function convertFrom(PartyRelationshipId $id): string
    {
        return (string) $id;
    }
}
