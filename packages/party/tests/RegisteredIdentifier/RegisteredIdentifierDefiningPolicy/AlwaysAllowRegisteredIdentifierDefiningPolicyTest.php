<?php

declare(strict_types=1);

namespace ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierDefiningPolicy;

use ArchIM\Party\RegisteredIdentifier\PassportNumber;
use ArchIM\Party\RegisteredIdentifier\Pesel;
use ArchIM\Party\RegisteredIdentifier\TaxNumber;
use ArchIM\Validity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AlwaysAllowRegisteredIdentifierDefiningPolicyTest extends TestCase
{
    #[Test]
    public function allows_when_no_existing_identifiers(): void
    {
        $policy = new AlwaysAllowRegisteredIdentifierDefiningPolicy();

        self::assertTrue($policy->isIdentifierDefinitionAllowedFor([], new Pesel('1234567')));
    }

    #[Test]
    public function allows_when_existing_identifiers_are_present(): void
    {
        $policy = new AlwaysAllowRegisteredIdentifierDefiningPolicy();
        $existing = [new Pesel('1111111'), new TaxNumber('CB-1')];

        self::assertTrue($policy->isIdentifierDefinitionAllowedFor($existing, new Pesel('2222222')));
    }

    #[Test]
    public function allows_all_identifier_types(): void
    {
        $policy = new AlwaysAllowRegisteredIdentifierDefiningPolicy();

        self::assertTrue($policy->isIdentifierDefinitionAllowedFor([], new TaxNumber('CB-1')));
        self::assertTrue($policy->isIdentifierDefinitionAllowedFor([], new Pesel('1234567')));
        self::assertTrue($policy->isIdentifierDefinitionAllowedFor([], new PassportNumber('42', Validity::always())));
    }
}
