<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address;

use ByDomain\ArchIM\FlowTestSupportMother;
use ByDomain\ArchIM\GlobalLocationNumber;
use ByDomain\ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy;
use ByDomain\ArchIM\Party\Address\AddressDefiningPolicy\AlwaysAllowAddressDefiningPolicy;
use ByDomain\ArchIM\Party\Address\AddressDefiningPolicy\NoDuplicateAddressesPolicy;
use ByDomain\ArchIM\Party\Addresses;
use ByDomain\ArchIM\Party\Event\EmailAddressDefined;
use ByDomain\ArchIM\Party\Event\EmailAddressRemoved;
use ByDomain\ArchIM\Party\Event\GeoAddressDefined;
use ByDomain\ArchIM\Party\Event\GeoAddressUpdated;
use ByDomain\ArchIM\Party\Event\GLNAddressDefined;
use ByDomain\ArchIM\Party\Event\GLNAddressRemoved;
use ByDomain\ArchIM\Party\PartyServices;
use ByDomain\ArchIM\Party\PrivateEvents;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressesGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\DefineAddress;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveAddress;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Validity;
use ByDomain\ArchIM\ZipCode;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class AddressesTest extends KernelTestCase
{
    private const string FIXED_TIME = '2026-04-19 10:00:00';
    private const string GLN_A = '1111111111111';
    private const string GLN_B = '2222222222222';
    private const string EMAIL_A = 'john.doe@example.com';
    private const string EMAIL_B = 'jane.doe@example.com';

    #[Test]
    public function should_define_gln_on_first_define(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $address = $this->gln($partyId, self::GLN_A);

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $address, definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertEquals(
            [new GLNAddressDefined(
                addressId: $address->id(),
                partyId: $partyId,
                details: $this->glnDetails(self::GLN_A),
                useTypes: [],
                validity: Validity::always(),
                definedAt: new \DateTimeImmutable(self::FIXED_TIME),
            )],
            PrivateEvents::recordedBy($ecotone),
        );
    }

    #[Test]
    public function should_define_distinct_gln_values_as_separate_addresses(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_B), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(2, $ecotone->getAggregate(Addresses::class, $partyId)->asArray());
    }

    #[Test]
    public function should_not_emit_when_defining_existing_gln_value(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        // same value, fresh candidate id — mirrors a migration replay of the same CompanyGLNAdded
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(0, PrivateEvents::recordedBy($ecotone));
        self::assertCount(1, $ecotone->getAggregate(Addresses::class, $partyId)->asArray());
    }

    #[Test]
    public function should_keep_single_gln_across_define_remove_define(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::REMOVE_ADDRESS, new RemoveAddress($partyId, $this->glnDetails(self::GLN_A), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(1, $ecotone->getAggregate(Addresses::class, $partyId)->asArray());
    }

    #[Test]
    public function should_remove_gln_by_value(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $address = $this->gln($partyId, self::GLN_A);
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $address, definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::REMOVE_ADDRESS, new RemoveAddress($partyId, $this->glnDetails(self::GLN_A), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertEquals(
            [new GLNAddressRemoved(
                addressId: $address->id(),
                partyId: $partyId,
                removedAt: new \DateTimeImmutable(self::FIXED_TIME),
            )],
            PrivateEvents::recordedBy($ecotone),
        );
        self::assertCount(0, $ecotone->getAggregate(Addresses::class, $partyId)->asArray());
    }

    #[Test]
    public function should_not_emit_when_removing_absent_gln_value(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::REMOVE_ADDRESS, new RemoveAddress($partyId, $this->glnDetails(self::GLN_B), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(0, PrivateEvents::recordedBy($ecotone));
        self::assertCount(1, $ecotone->getAggregate(Addresses::class, $partyId)->asArray());
    }

    #[Test]
    public function should_only_remove_matching_gln_when_party_has_multiple(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_B), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::REMOVE_ADDRESS, new RemoveAddress($partyId, $this->glnDetails(self::GLN_A), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $addresses = $ecotone->getAggregate(Addresses::class, $partyId)->asArray();
        self::assertCount(1, $addresses);
        self::assertSame(self::GLN_B, (string) $addresses[0]->addressDetails());
    }

    #[Test]
    public function should_not_emit_when_removing_from_party_without_addresses(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::REMOVE_ADDRESS, new RemoveAddress($partyId, $this->glnDetails(self::GLN_A), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(0, PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function should_define_email_on_first_define(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $address = $this->email($partyId, self::EMAIL_A);

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $address, definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertEquals(
            [new EmailAddressDefined(
                addressId: $address->id(),
                partyId: $partyId,
                details: $this->emailDetails(self::EMAIL_A),
                useTypes: [],
                validity: Validity::always(),
                definedAt: new \DateTimeImmutable(self::FIXED_TIME),
            )],
            PrivateEvents::recordedBy($ecotone),
        );
    }

    #[Test]
    public function should_define_distinct_email_values_as_separate_addresses(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->email($partyId, self::EMAIL_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->email($partyId, self::EMAIL_B), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(2, $ecotone->getAggregate(Addresses::class, $partyId)->asArray());
    }

    #[Test]
    public function should_not_emit_when_defining_existing_email_value(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->email($partyId, self::EMAIL_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->email($partyId, self::EMAIL_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(0, PrivateEvents::recordedBy($ecotone));
        self::assertCount(1, $ecotone->getAggregate(Addresses::class, $partyId)->asArray());
    }

    #[Test]
    public function should_keep_single_email_across_define_remove_define(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->email($partyId, self::EMAIL_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::REMOVE_ADDRESS, new RemoveAddress($partyId, $this->emailDetails(self::EMAIL_A), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->email($partyId, self::EMAIL_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(1, $ecotone->getAggregate(Addresses::class, $partyId)->asArray());
    }

    #[Test]
    public function should_remove_email_by_value(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $address = $this->email($partyId, self::EMAIL_A);
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $address, definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::REMOVE_ADDRESS, new RemoveAddress($partyId, $this->emailDetails(self::EMAIL_A), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertEquals(
            [new EmailAddressRemoved(
                addressId: $address->id(),
                partyId: $partyId,
                removedAt: new \DateTimeImmutable(self::FIXED_TIME),
            )],
            PrivateEvents::recordedBy($ecotone),
        );
        self::assertCount(0, $ecotone->getAggregate(Addresses::class, $partyId)->asArray());
    }

    #[Test]
    public function should_not_emit_when_removing_absent_email_value(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->email($partyId, self::EMAIL_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::REMOVE_ADDRESS, new RemoveAddress($partyId, $this->emailDetails(self::EMAIL_B), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(0, PrivateEvents::recordedBy($ecotone));
        self::assertCount(1, $ecotone->getAggregate(Addresses::class, $partyId)->asArray());
    }

    #[Test]
    public function should_only_remove_matching_email_when_party_has_multiple(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->email($partyId, self::EMAIL_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->email($partyId, self::EMAIL_B), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::REMOVE_ADDRESS, new RemoveAddress($partyId, $this->emailDetails(self::EMAIL_A), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $addresses = $ecotone->getAggregate(Addresses::class, $partyId)->asArray();
        self::assertCount(1, $addresses);
        self::assertSame(self::EMAIL_B, (string) $addresses[0]->addressDetails());
    }

    #[Test]
    public function should_rebuild_email_state_from_events(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $address = $this->email($partyId, self::EMAIL_A);

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $address, definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $rebuilt = $ecotone->getAggregate(Addresses::class, $partyId)->asArray();
        self::assertCount(1, $rebuilt);
        self::assertInstanceOf(EmailAddress::class, $rebuilt[0]);
        self::assertTrue($rebuilt[0]->id()->equals($address->id()));
    }

    #[Test]
    public function should_define_email_without_touching_a_coexisting_gln_address(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->email($partyId, self::EMAIL_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $events = PrivateEvents::recordedBy($ecotone);
        self::assertCount(1, $events);
        self::assertInstanceOf(EmailAddressDefined::class, $events[0]);
        self::assertCount(2, $ecotone->getAggregate(Addresses::class, $partyId)->asArray());
    }

    #[Test]
    public function should_define_geo_on_first_define(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $address = $this->geoWith($partyId, 'Main St', 'Warsaw');

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $address, definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $events = PrivateEvents::recordedBy($ecotone);
        self::assertCount(1, $events);
        self::assertInstanceOf(GeoAddressDefined::class, $events[0]);
        self::assertTrue($events[0]->addressId->equals($address->id()));
    }

    #[Test]
    public function should_update_single_geo_in_place_reusing_its_id(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $first = $this->geoWith($partyId, 'Old St', 'Warsaw');
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $first, definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        // a different geo (fresh candidate id + new details) updates the single existing geo in place
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->geoWith($partyId, 'New St', 'Krakow'), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $events = PrivateEvents::recordedBy($ecotone);
        self::assertCount(1, $events);
        self::assertInstanceOf(GeoAddressUpdated::class, $events[0]);
        self::assertTrue($events[0]->addressId->equals($first->id()));

        $addresses = $ecotone->getAggregate(Addresses::class, $partyId)->asArray();
        self::assertCount(1, $addresses);
        self::assertSame('New St', $addresses[0]->street());
    }

    #[Test]
    public function should_not_emit_when_geo_details_unchanged(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->geoWith($partyId, 'Main St', 'Warsaw'), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->geoWith($partyId, 'Main St', 'Warsaw'), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(0, PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function should_update_geo_without_touching_a_coexisting_gln_address(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $geo = $this->geoWith($partyId, 'Old St', 'Warsaw');
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $geo, definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->geoWith($partyId, 'New St', 'Krakow'), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $events = PrivateEvents::recordedBy($ecotone);
        self::assertCount(1, $events);
        self::assertInstanceOf(GeoAddressUpdated::class, $events[0]);
        self::assertTrue($events[0]->addressId->equals($geo->id()));
        self::assertCount(2, $ecotone->getAggregate(Addresses::class, $partyId)->asArray());
    }

    #[Test]
    public function should_rebuild_geo_state_from_events(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $address = $this->geoWith($partyId, 'Main St', 'Warsaw');

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $address, definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $rebuilt = $ecotone->getAggregate(Addresses::class, $partyId)->asArray();
        self::assertCount(1, $rebuilt);
        self::assertInstanceOf(GeoAddress::class, $rebuilt[0]);
        self::assertTrue($rebuilt[0]->id()->equals($address->id()));
    }

    #[Test]
    public function should_emit_no_event_when_policy_rejects_first_define(): void
    {
        $policy = new class implements AddressDefiningPolicy {
            public function isAddressDefinitionAllowedFor(array $addresses, Address $address): bool
            {
                return false;
            }
        };
        $ecotone = $this->bootstrapEcotone($policy);
        $partyId = PartyId::random();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(0, PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function should_emit_no_event_when_policy_rejects_subsequent_define(): void
    {
        $policy = new class implements AddressDefiningPolicy {
            public function isAddressDefinitionAllowedFor(array $addresses, Address $address): bool
            {
                return $addresses === [];
            }
        };
        $ecotone = $this->bootstrapEcotone($policy);
        $partyId = PartyId::random();
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_B), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(0, PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function should_emit_no_event_when_policy_rejects_geo_update(): void
    {
        $policy = new class implements AddressDefiningPolicy {
            private int $calls = 0;

            public function isAddressDefinitionAllowedFor(array $addresses, Address $address): bool
            {
                return $this->calls++ === 0;
            }
        };
        $ecotone = $this->bootstrapEcotone($policy);
        $partyId = PartyId::random();
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->geoWith($partyId, 'Old St', 'Warsaw'), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->geoWith($partyId, 'New St', 'Krakow'), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(0, PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function should_pass_other_addresses_but_not_self_to_policy_on_geo_update(): void
    {
        $capturingPolicy = new class implements AddressDefiningPolicy {
            /** @var Address[][] */
            public array $receivedAddressesPerCall = [];

            public function isAddressDefinitionAllowedFor(array $addresses, Address $address): bool
            {
                $this->receivedAddressesPerCall[] = $addresses;

                return true;
            }
        };
        $ecotone = $this->bootstrapEcotone($capturingPolicy);
        $partyId = PartyId::random();
        $gln = $this->gln($partyId, self::GLN_A);
        $geo = $this->geoWith($partyId, 'Old St', 'Warsaw');
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $gln, definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $geo, definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->geoWith($partyId, 'New St', 'Krakow'), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $updateCallAddresses = end($capturingPolicy->receivedAddressesPerCall);
        self::assertCount(1, $updateCallAddresses, 'Update path must filter self — only other addresses should reach the policy.');
        self::assertTrue($updateCallAddresses[0]->id()->equals($gln->id()));
    }

    #[Test]
    public function should_dedup_same_gln_value_even_under_no_duplicate_policy(): void
    {
        $ecotone = $this->bootstrapEcotone(new NoDuplicateAddressesPolicy());
        $partyId = PartyId::random();
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $this->gln($partyId, self::GLN_A), definedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(0, PrivateEvents::recordedBy($ecotone));
        self::assertCount(1, $ecotone->getAggregate(Addresses::class, $partyId)->asArray());
    }

    private function gln(PartyId $partyId, string $value): GLNAddress
    {
        return new GLNAddress(AddressId::random(), $partyId, $this->glnDetails($value), []);
    }

    private function email(PartyId $partyId, string $value): EmailAddress
    {
        return new EmailAddress(AddressId::random(), $partyId, $this->emailDetails($value), []);
    }

    private function geoWith(PartyId $partyId, string $street, string $city): GeoAddress
    {
        return new GeoAddress(AddressId::random(), $partyId, $this->geoDetails($street, $city), []);
    }

    private function glnDetails(string $value): GLNAddressDetails
    {
        return GLNAddressDetails::of(new GlobalLocationNumber($value));
    }

    private function emailDetails(string $value): EmailAddressDetails
    {
        return EmailAddressDetails::of($value);
    }

    private function geoDetails(string $street, string $city): GeoAddressDetails
    {
        return GeoAddressDetails::from('Acme', $street, '10', '2A', $city, ZipCode::of('12-345'), 'pl');
    }

    private function bootstrapEcotone(?AddressDefiningPolicy $policy = null): FlowTestSupport
    {
        return FlowTestSupportMother::createBuilder()
            ->withClassesToResolve([
                Addresses::class,
            ])
            ->withAddedNamespaces([
                'ByDomain\ArchIM\Party',
            ])
            ->withContainer([
                ...PartyServices::all(),
                AddressDefiningPolicy::class => $policy ?? new AlwaysAllowAddressDefiningPolicy(),
            ])
            ->withInMemoryEventSourcedRepository()
            ->build()
        ;
    }
}
