<?php

declare(strict_types=1);

namespace ArchIM\Party\Address\AddressDefiningPolicy;

use ArchIM\GlobalLocationNumber;
use ArchIM\Party\Address\EmailAddress;
use ArchIM\Party\Address\EmailAddressDetails;
use ArchIM\Party\Address\GLNAddress;
use ArchIM\Party\Address\GLNAddressDetails;
use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Validity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class NoDuplicateAddressesPolicyTest extends TestCase
{
    #[Test]
    public function an_address_of_the_same_kind_and_details_is_a_duplicate(): void
    {
        $party = PartyId::random();
        $existing = [self::gln($party, '1111111111111'), new EmailAddress(AddressId::random(), $party, EmailAddressDetails::of('office@acme.example'), [])];
        $policy = new NoDuplicateAddressesPolicy();

        self::assertFalse($policy->isAddressDefinitionAllowedFor($existing, self::gln($party, '1111111111111')));
        self::assertTrue($policy->isAddressDefinitionAllowedFor($existing, self::gln($party, '2222222222222')));
        self::assertTrue($policy->isAddressDefinitionAllowedFor([], self::gln($party, '1111111111111')));
    }

    #[Test]
    public function an_address_is_valid_always_unless_given_a_validity(): void
    {
        $party = PartyId::random();
        $until = Validity::until(new \DateTimeImmutable('2027-01-01T00:00:00+00:00'));

        self::assertTrue(self::gln($party, '1111111111111')->validity()->equals(Validity::always()));
        self::assertTrue(new GLNAddress(AddressId::random(), $party, GLNAddressDetails::of(new GlobalLocationNumber('1111111111111')), [], $until)->validity()->equals($until));
    }

    private static function gln(PartyId $party, string $number): GLNAddress
    {
        return new GLNAddress(AddressId::random(), $party, GLNAddressDetails::of(new GlobalLocationNumber($number)), []);
    }
}
