<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address;

use ByDomain\ArchIM\GlobalLocationNumber;
use ByDomain\ArchIM\Party\Event\EmailAddressDefined;
use ByDomain\ArchIM\Party\Event\EmailAddressRemoved;
use ByDomain\ArchIM\Party\Event\EmailAddressUpdated;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Validity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class EmailAddressTest extends TestCase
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
        $address = $this->makeAddress(useTypes: [AddressUseType::BILLING, AddressUseType::CONTACT]);

        // then
        $this->assertSame([AddressUseType::BILLING, AddressUseType::CONTACT], $address->useTypes());
    }

    #[Test]
    public function should_return_email_address_details_as_address_details(): void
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
        $a = $this->makeAddress(id: $id, partyId: $partyId, details: $this->makeDetails('john@example.com'));
        $b = $this->makeAddress(id: $id, partyId: $partyId, details: $this->makeDetails('john@example.com'));

        // expect
        $this->assertTrue($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_when_details_differ(): void
    {
        // given
        $id = AddressId::random();
        $partyId = PartyId::random();
        $a = $this->makeAddress(id: $id, partyId: $partyId, details: $this->makeDetails('john@example.com'));
        $b = $this->makeAddress(id: $id, partyId: $partyId, details: $this->makeDetails('jane@example.com'));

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
        $original = $this->makeAddress(id: $id, partyId: $partyId, details: $this->makeDetails('john@example.com'));
        $changed = $this->makeAddress(id: $id, partyId: $partyId, details: $this->makeDetails('jane@example.com'));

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
    public function should_be_same_identity_when_details_match_regardless_of_id(): void
    {
        // given
        $a = $this->makeAddress(details: $this->makeDetails('john@example.com'));
        $b = $this->makeAddress(details: $this->makeDetails('john@example.com'));

        // expect
        $this->assertTrue($a->isSameIdentityAs($b));
    }

    #[Test]
    public function should_not_be_same_identity_when_details_differ(): void
    {
        // given
        $a = $this->makeAddress(details: $this->makeDetails('john@example.com'));
        $b = $this->makeAddress(details: $this->makeDetails('jane@example.com'));

        // expect
        $this->assertFalse($a->isSameIdentityAs($b));
    }

    #[Test]
    public function should_not_be_same_identity_as_a_different_address_type(): void
    {
        // given
        $address = $this->makeAddress();
        $other = new GLNAddress(
            AddressId::random(),
            PartyId::random(),
            GLNAddressDetails::of(new GlobalLocationNumber('1234567890123')),
            [],
        );

        // expect
        $this->assertFalse($address->isSameIdentityAs($other));
    }

    #[Test]
    public function should_return_new_instance_with_given_id(): void
    {
        // given
        $address = $this->makeAddress();
        $newId = AddressId::random();

        // when
        $withNewId = $address->withId($newId);

        // then
        $this->assertNotSame($address, $withNewId);
        $this->assertTrue($withNewId->id()->equals($newId));
        $this->assertTrue($withNewId->partyId()->equals($address->partyId()));
        $this->assertSame($address->addressDetails(), $withNewId->addressDetails());
        $this->assertSame($address->useTypes(), $withNewId->useTypes());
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
        $this->assertInstanceOf(EmailAddressDefined::class, $event);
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
        $this->assertInstanceOf(EmailAddressUpdated::class, $event);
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
        $this->assertInstanceOf(EmailAddressRemoved::class, $event);
        $this->assertTrue($event->addressId()->equals($address->id()));
        $this->assertTrue($event->partyId()->equals($address->partyId()));
        $this->assertSame($at, $event->removedAt);
    }

    private function makeDetails(string $email = 'john.doe@example.com'): EmailAddressDetails
    {
        return EmailAddressDetails::of($email);
    }

    private function makeAddress(
        ?AddressId $id = null,
        ?PartyId $partyId = null,
        ?EmailAddressDetails $details = null,
        array $useTypes = [],
        ?Validity $validity = null,
    ): EmailAddress {
        return new EmailAddress(
            $id ?? AddressId::random(),
            $partyId ?? PartyId::random(),
            $details ?? $this->makeDetails(),
            $useTypes,
            $validity,
        );
    }
}
