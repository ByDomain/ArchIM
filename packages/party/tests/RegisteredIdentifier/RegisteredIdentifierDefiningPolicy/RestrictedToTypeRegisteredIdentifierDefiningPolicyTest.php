<?php

declare(strict_types=1);

namespace ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierDefiningPolicy;

use ArchIM\Party\RegisteredIdentifier\PassportNumber;
use ArchIM\Party\RegisteredIdentifier\Pesel;
use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierType;
use ArchIM\Party\RegisteredIdentifier\TaxNumber;
use ArchIM\Validity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class RestrictedToTypeRegisteredIdentifierDefiningPolicyTest extends TestCase
{
    #[Test]
    public function should_allow_identifier_of_allowed_type(): void
    {
        $policy = new RestrictedToTypeRegisteredIdentifierDefiningPolicy([RegisteredIdentifierByTypeRestriction::infinite(RegisteredIdentifierType::PESEL)]);

        $this->assertTrue($policy->isIdentifierDefinitionAllowedFor([], new Pesel('1234567890')));
        $this->assertFalse($policy->isIdentifierDefinitionAllowedFor([], new PassportNumber('1230987', Validity::always())));
    }

    #[Test]
    public function should_allow_when_type_is_one_of_multiple_allowed_types(): void
    {
        $policy = new RestrictedToTypeRegisteredIdentifierDefiningPolicy([
            RegisteredIdentifierByTypeRestriction::infinite(RegisteredIdentifierType::PESEL),
            RegisteredIdentifierByTypeRestriction::infinite(RegisteredIdentifierType::VAT),
        ]);

        $this->assertTrue($policy->isIdentifierDefinitionAllowedFor([], new TaxNumber('1234567890')));
        $this->assertFalse($policy->isIdentifierDefinitionAllowedFor([], new PassportNumber('123456', Validity::always())));
    }

    #[Test]
    public function should_allow_for_defined_amount(): void
    {
        $policy = new RestrictedToTypeRegisteredIdentifierDefiningPolicy([
            RegisteredIdentifierByTypeRestriction::unique(RegisteredIdentifierType::PESEL),
            RegisteredIdentifierByTypeRestriction::with(2, RegisteredIdentifierType::VAT),
        ]);

        $this->assertTrue($policy->isIdentifierDefinitionAllowedFor([], new TaxNumber('123')));
        $this->assertTrue($policy->isIdentifierDefinitionAllowedFor([new TaxNumber('123')], new TaxNumber('456')));
        $this->assertFalse($policy->isIdentifierDefinitionAllowedFor([new TaxNumber('123'), new TaxNumber('456')], new TaxNumber('789')));

        $this->assertTrue($policy->isIdentifierDefinitionAllowedFor([], new Pesel('123')));
        $this->assertFalse($policy->isIdentifierDefinitionAllowedFor([new Pesel('123')], new Pesel('456')));
    }

    #[Test]
    public function should_count_only_identifiers_of_the_restricted_type(): void
    {
        $policy = new RestrictedToTypeRegisteredIdentifierDefiningPolicy([
            RegisteredIdentifierByTypeRestriction::unique(RegisteredIdentifierType::PESEL),
            RegisteredIdentifierByTypeRestriction::infinite(RegisteredIdentifierType::VAT),
        ]);

        $this->assertTrue($policy->isIdentifierDefinitionAllowedFor([new TaxNumber('123'), new TaxNumber('456')], new Pesel('123')));
    }
}
