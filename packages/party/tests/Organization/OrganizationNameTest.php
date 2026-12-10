<?php

declare(strict_types=1);

namespace ArchIM\Party\Organization;

use ArchIM\Validity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class OrganizationNameTest extends TestCase
{
    #[Test]
    public function should_create_organization_name_via_constructor(): void
    {
        $name = new OrganizationName('Acme Ltd', OrganizationNameUse::legalForm, Validity::always());

        $this->assertSame('Acme Ltd', $name->value);
        $this->assertSame(OrganizationNameUse::legalForm, $name->use);
        $this->assertTrue($name->validity->equals(Validity::always()));
    }

    #[Test]
    public function should_create_organization_name_via_factory_method_with_default_validity(): void
    {
        $name = OrganizationName::of('Acme Ltd', OrganizationNameUse::general);

        $this->assertSame('Acme Ltd', $name->value);
        $this->assertSame(OrganizationNameUse::general, $name->use);
        $this->assertTrue($name->validity->equals(Validity::always()));
    }

    #[Test]
    public function should_create_organization_name_via_factory_method_with_explicit_validity(): void
    {
        $validity = new Validity(
            new \DateTimeImmutable('2026-01-01'),
            new \DateTimeImmutable('2027-01-01'),
        );
        $name = OrganizationName::of('Acme Ltd', OrganizationNameUse::general, $validity);

        $this->assertTrue($name->validity->equals($validity));
    }

    #[Test]
    public function should_throw_when_name_is_empty(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OrganizationName('', OrganizationNameUse::legalForm, Validity::always());
    }

    #[Test]
    public function should_return_value_from_to_string(): void
    {
        $name = OrganizationName::of('Acme Ltd', OrganizationNameUse::legalForm);

        $this->assertSame('Acme Ltd', (string) $name);
    }

    #[Test]
    public function should_be_equal_when_value_use_and_validity_match(): void
    {
        $a = OrganizationName::of('Acme Ltd', OrganizationNameUse::legalForm);
        $b = OrganizationName::of('Acme Ltd', OrganizationNameUse::legalForm);

        $this->assertTrue($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_value_differs(): void
    {
        $a = OrganizationName::of('Acme Ltd', OrganizationNameUse::legalForm);
        $b = OrganizationName::of('Other Ltd', OrganizationNameUse::legalForm);

        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_use_differs(): void
    {
        $a = OrganizationName::of('Acme Ltd', OrganizationNameUse::legalForm);
        $b = OrganizationName::of('Acme Ltd', OrganizationNameUse::general);

        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_validity_differs(): void
    {
        $a = OrganizationName::of('Acme Ltd', OrganizationNameUse::legalForm);
        $b = OrganizationName::of(
            'Acme Ltd',
            OrganizationNameUse::legalForm,
            new Validity(new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2027-01-01')),
        );

        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_to_non_organization_name_value(): void
    {
        $name = OrganizationName::of('Acme Ltd', OrganizationNameUse::legalForm);

        $this->assertFalse($name->equals(null));
        $this->assertFalse($name->equals('Acme Ltd'));
    }

    #[Test]
    public function expire_returns_new_name_with_valid_to_set_to_given_instant(): void
    {
        $expireAt = new \DateTimeImmutable('2026-06-01');
        $original = OrganizationName::of('Acme Ltd', OrganizationNameUse::general);

        $expired = $original->expire($expireAt);

        $this->assertSame($original->value, $expired->value);
        $this->assertSame($original->use, $expired->use);
        $this->assertSame($original->validity->validFrom, $expired->validity->validFrom);
        $this->assertSame($expireAt, $expired->validity->validTo);
        // original must be untouched (readonly)
        $this->assertTrue($original->validity->equals(Validity::always()));
    }

    #[Test]
    public function is_valid_at_a_moment_within_its_validity(): void
    {
        $current = OrganizationName::of('Acme Ltd', OrganizationNameUse::general);
        $past = OrganizationName::of(
            'Acme Ltd',
            OrganizationNameUse::general,
            new Validity(new \DateTimeImmutable('2020-01-01'), new \DateTimeImmutable('2021-01-01')),
        );

        $at = new \DateTimeImmutable('2026-12-01T10:00:00+00:00');
        $this->assertTrue($current->isValidAt($at));
        $this->assertFalse($past->isValidAt($at));
        $this->assertTrue($past->isValidAt(new \DateTimeImmutable('2021-01-01')), 'an end is inclusive');
    }
}
