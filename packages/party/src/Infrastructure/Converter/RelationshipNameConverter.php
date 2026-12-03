<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure\Converter;

use ArchIM\Party\PartyRelationship\RelationshipName;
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
