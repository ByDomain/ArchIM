<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure\Converter;

use ArchIM\Party\RegisteredIdentifier\PassportNumber;
use ArchIM\Party\RegisteredIdentifier\Pesel;
use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierType;
use ArchIM\Party\RegisteredIdentifier\TaxNumber;
use ArchIM\Party\RegisteredIdentifier\TextualRegisteredIdentifier;
use Ecotone\Messaging\Attribute\Converter;

final class RegisteredIdentifierConverter
{
    #[Converter]
    public function convertTo(array $value): RegisteredIdentifier
    {
        return match (RegisteredIdentifierType::from($value['type'])) {
            RegisteredIdentifierType::PASSPORT => PassportNumber::fromArray($value),
            RegisteredIdentifierType::PESEL => Pesel::fromArray($value),
            RegisteredIdentifierType::VAT => TaxNumber::fromArray($value),
            RegisteredIdentifierType::TEXT => TextualRegisteredIdentifier::fromArray($value),
        };
    }

    #[Converter]
    public function convertFrom(RegisteredIdentifier $identifier): array
    {
        $payload = $identifier->toArray();
        $payload['type'] = $identifier->type()->value;

        return $payload;
    }
}
