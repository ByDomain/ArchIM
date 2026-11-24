<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\RegisteredIdentifier\PassportNumber;
use ByDomain\ArchIM\Party\RegisteredIdentifier\Pesel;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierType;
use ByDomain\ArchIM\Party\RegisteredIdentifier\TaxNumber;
use ByDomain\ArchIM\Party\RegisteredIdentifier\TextualRegisteredIdentifier;
use ByDomain\ArchIM\Validity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RegisteredIdentifierConverterTest extends TestCase
{
    #[Test]
    #[DataProvider('identifiers')]
    public function round_trips_every_identifier_type(RegisteredIdentifier $identifier): void
    {
        $converter = new RegisteredIdentifierConverter();

        self::assertEquals($identifier, $converter->convertTo($converter->convertFrom($identifier)));
    }

    public static function identifiers(): \Generator
    {
        $validity = Validity::always();

        foreach (RegisteredIdentifierType::cases() as $type) {
            yield $type->value => [match ($type) {
                RegisteredIdentifierType::PASSPORT => new PassportNumber('AB1234567', $validity),
                RegisteredIdentifierType::PESEL => Pesel::fromArray(['value' => '44051401359', 'validity' => $validity->toArray()]),
                RegisteredIdentifierType::VAT => TaxNumber::fromArray(['value' => 'PL5260250274', 'validity' => $validity->toArray()]),
                RegisteredIdentifierType::TEXT => new TextualRegisteredIdentifier('internal-42', $validity),
            }];
        }
    }
}
