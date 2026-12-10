<?php

declare(strict_types=1);

namespace ArchIM\Party\Address;

use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\ZipCode;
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
        $this->assertTrue($address->isValidAt(new \DateTimeImmutable('@0')));
        $this->assertTrue($address->isValidAt(new \DateTimeImmutable('+10 years')));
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
