<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\PartyRelationship\RelationshipName;
use Ecotone\Messaging\Attribute\Converter;

final class RelationshipNameConverter
{
    #[Converter]
    public function convertTo(string $value): RelationshipName
    {
        return RelationshipName::of($value);
    }

    #[Converter]
    public function convertFrom(RelationshipName $name): string
    {
        return (string) $name;
    }
}
