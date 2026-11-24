<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\RegisteredIdentifier\PassportNumber;
use ByDomain\ArchIM\Party\RegisteredIdentifier\Pesel;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierType;
use ByDomain\ArchIM\Party\RegisteredIdentifier\TaxNumber;
use ByDomain\ArchIM\Party\RegisteredIdentifier\TextualRegisteredIdentifier;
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
