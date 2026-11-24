<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address;

use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\ZipCode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class GeoAddressTest extends TestCase
{
    #[Test]
    public function should_expose_fields_from_geo_address_details(): void
    {
        // given
        $zip = ZipCode::of('12-345');
        $details = GeoAddressDetails::from('Acme Ltd', 'Main St', '10', '2A', 'Warsaw', $zip, 'pl');
        $address = $this->makeAddress(details: $details);

        // then
        $this->assertSame('Acme Ltd', $address->name());
        $this->assertSame('Main St', $address->street());
        $this->assertSame('10', $address->building());
        $this->assertSame('2A', $address->flat());
        $this->assertSame('Warsaw', $address->city());
        $this->assertTrue($address->zip()->equals($zip));
        $this->assertSame('pl', $address->country());
    }

    #[Test]
    public function should_expose_id_and_party_id(): void
    {
        // given
        $id = AddressId::random();
        $partyId = PartyId::random();
        $address = $this->makeAddress(id: $id, partyId: $partyId);

        // then
        $this->assertTrue($address->id()->equals($id));
        $this->assertTrue($address->partyId()->equals($partyId));
    }

    #[Test]
    public function should_expose_use_types(): void
    {
        // given
        $address = $this->makeAddress(useTypes: [AddressUseType::BILLING, AddressUseType::MAILING]);

        // then
        $this->assertSame([AddressUseType::BILLING, AddressUseType::MAILING], $address->useTypes());
    }

    #[Test]
    public function should_return_geo_address_details_as_address_details(): void
    {
        // given
        $details = $this->makeDetails();
        $address = $this->makeAddress(details: $details);

        // then
        $this->assertSame($details, $address->addressDetails());
    }

    #[Test]
    public function should_be_always_valid_by_default(): void
    {
        // given
        $address = $this->makeAddress();

        // then
        $this->assertTrue($address->isCurrentlyValid());
        $this->assertTrue($address->isValidAt(new \DateTimeImmutable('@0')));
        $this->assertTrue($address->isValidAt(new \DateTimeImmutable('+10 years')));
    }

    #[Test]
    public function should_be_equal_when_id_party_id_and_details_all_match(): void
    {
        // given
        $id = AddressId::random();
        $partyId = PartyId::random();
        $details = $this->makeDetails('Company A');
        $a = $this->makeAddress(id: $id, partyId: $partyId, details: $details);
        $b = $this->makeAddress(id: $id, partyId: $partyId, details: $this->makeDetails('Company A'));

        // expect
        $this->assertTrue($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_details_differ(): void
    {
        // given
        $id = AddressId::random();
        $partyId = PartyId::random();
        $a = $this->makeAddress(id: $id, partyId: $partyId, details: $this->makeDetails('Company A'));
        $b = $this->makeAddress(id: $id, partyId: $partyId, details: $this->makeDetails('Company B'));

        // expect
        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_id_differs(): void
    {
        // given
        $partyId = PartyId::random();
        $a = $this->makeAddress(partyId: $partyId);
        $b = $this->makeAddress(partyId: $partyId);

        // expect
        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_to_non_address_value(): void
    {
        $this->assertFalse($this->makeAddress()->equals(null));
        $this->assertFalse($this->makeAddress()->equals('address'));
    }

    #[Test]
    public function should_detect_difference_when_details_change(): void
    {
        // given
        $id = AddressId::random();
        $partyId = PartyId::random();
        $original = $this->makeAddress(id: $id, partyId: $partyId, details: $this->makeDetails('Original'));
        $changed = $this->makeAddress(id: $id, partyId: $partyId, details: $this->makeDetails('Changed'));

        // expect
        $this->assertTrue($original->differsFrom($changed));
    }

    #[Test]
    public function should_not_detect_difference_when_details_are_the_same(): void
    {
        // given
        $id = AddressId::random();
        $partyId = PartyId::random();
        $details = $this->makeDetails();
        $a = $this->makeAddress(id: $id, partyId: $partyId, details: $details);
        $b = $this->makeAddress(id: $id, partyId: $partyId, details: $this->makeDetails());

        // expect
        $this->assertFalse($a->differsFrom($b));
    }

    #[Test]
    public function should_contain_id_party_id_and_details_in_string_representation(): void
    {
        // given
        $id = AddressId::random();
        $partyId = PartyId::random();
        $address = $this->makeAddress(id: $id, partyId: $partyId);

        // then
        $string = (string) $address;
        $this->assertStringContainsString('GeoAddress', $string);
        $this->assertStringContainsString((string) $id, $string);
        $this->assertStringContainsString((string) $partyId, $string);
    }

    private function makeDetails(string $name = 'Acme Ltd'): GeoAddressDetails
    {
        return GeoAddressDetails::from($name, 'Main St', '10', '2A', 'Warsaw', ZipCode::of('12-345'), 'pl');
    }

    private function makeAddress(
        ?AddressId $id = null,
        ?PartyId $partyId = null,
        ?GeoAddressDetails $details = null,
        array $useTypes = [],
    ): GeoAddress {
        return new GeoAddress(
            $id ?? AddressId::random(),
            $partyId ?? PartyId::random(),
            $details ?? $this->makeDetails(),
            $useTypes,
        );
    }
}
