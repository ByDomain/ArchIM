<?php

declare(strict_types=1);

namespace ArchIM\Party\Address;

use ArchIM\GlobalLocationNumber;
use ArchIM\Party\Event\GLNAddressDefined;
use ArchIM\Party\Event\GLNAddressRemoved;
use ArchIM\Party\Event\GLNAddressUpdated;
use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Validity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class GLNAddressTest extends TestCase
{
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
        $address = $this->makeAddress(useTypes: [AddressUseType::BILLING, AddressUseType::SHIPPING]);

        // then
        $this->assertSame([AddressUseType::BILLING, AddressUseType::SHIPPING], $address->useTypes());
    }

    #[Test]
    public function should_return_gln_address_details_as_address_details(): void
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
    public function should_convert_to_address_defined_event(): void
    {
        // given
        $id = AddressId::random();
        $partyId = PartyId::random();
        $details = $this->makeDetails();
        $validity = Validity::always();
        $address = $this->makeAddress(id: $id, partyId: $partyId, details: $details, useTypes: [AddressUseType::CONTACT], validity: $validity);
        $at = new \DateTimeImmutable('2026-01-01');

        // when
        $event = $address->toAddressDefinedEvent($at);

        // then
        $this->assertInstanceOf(GLNAddressDefined::class, $event);
        $this->assertTrue($event->addressId()->equals($id));
        $this->assertTrue($event->partyId()->equals($partyId));
        $this->assertSame($details, $event->details);
        $this->assertSame([AddressUseType::CONTACT], $event->useTypes);
        $this->assertTrue($validity->equals($event->validity));
        $this->assertSame($at, $event->definedAt);
    }

    #[Test]
    public function should_convert_to_address_updated_event(): void
    {
        // given
        $address = $this->makeAddress();
        $at = new \DateTimeImmutable('2026-01-01');

        // when
        $event = $address->toAddressUpdatedEvent($at);

        // then
        $this->assertInstanceOf(GLNAddressUpdated::class, $event);
        $this->assertTrue($event->addressId()->equals($address->id()));
        $this->assertTrue($event->partyId()->equals($address->partyId()));
        $this->assertSame($address->addressDetails(), $event->details);
        $this->assertSame($at, $event->updatedAt);
    }

    #[Test]
    public function should_convert_to_address_removed_event(): void
    {
        // given
        $address = $this->makeAddress();
        $at = new \DateTimeImmutable('2026-01-01');

        // when
        $event = $address->toAddressRemovedEvent($at);

        // then
        $this->assertInstanceOf(GLNAddressRemoved::class, $event);
        $this->assertTrue($event->addressId()->equals($address->id()));
        $this->assertTrue($event->partyId()->equals($address->partyId()));
        $this->assertSame($at, $event->removedAt);
    }

    private function makeDetails(string $gln = '1234567890123'): GLNAddressDetails
    {
        return GLNAddressDetails::of(new GlobalLocationNumber($gln));
    }

    private function makeAddress(
        ?AddressId $id = null,
        ?PartyId $partyId = null,
        ?GLNAddressDetails $details = null,
        array $useTypes = [],
        ?Validity $validity = null,
    ): GLNAddress {
        return new GLNAddress(
            $id ?? AddressId::random(),
            $partyId ?? PartyId::random(),
            $details ?? $this->makeDetails(),
            $useTypes,
            $validity,
        );
    }
}
