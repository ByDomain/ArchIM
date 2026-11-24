<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use ByDomain\ArchIM\Ordering\PublishedLanguage\Address\EmailAddress;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Address\GeoAddress;
use ByDomain\ArchIM\Ordering\RoleValidation\AlwaysValidRolePolicy;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class OrderPartiesTest extends TestCase
{
    private OrderParties $orderParties;
    private PartyInOrder $party1;
    private PartyInOrder $party2;
    private PartyInOrder $party3;

    protected function setUp(): void
    {
        $this->orderParties = OrderParties::of([
            $this->party1 = PartyInOrder::of(
                PartySnapshot::of('52409130-f7d0-4a67-8aa0-04b615fff7d7', 'party #1'),
                RoleInOrder::of(RoleInOrder::ORDERER),
                RoleInOrder::of(RoleInOrder::EXECUTOR),
            ),
            $this->party2 = PartyInOrder::of(
                PartySnapshot::of('8d7e57ae-18dd-4799-89d3-13176aea6e0e', 'party #2'),
                RoleInOrder::of(RoleInOrder::EXECUTOR),
            ),
            $this->party3 = PartyInOrder::of(
                PartySnapshot::of('a5f4c722-9b59-446b-892c-4086793be1fe', 'party #3'),
                RoleInOrder::of(RoleInOrder::PAYER),
            ),
        ], new AlwaysValidRolePolicy());
    }

    #[Test]
    public function order_parties(): void
    {
        self::assertTrue(OrderParties::of([], new AlwaysValidRolePolicy())->isEmpty());
        self::assertTrue(OrderParties::empty()->isEmpty());

        self::assertEquals([$this->party1, $this->party2, $this->party3], $this->orderParties->parties());
        self::assertEquals([$this->party1, $this->party2], $this->orderParties->partiesWithRole(RoleInOrder::of(RoleInOrder::EXECUTOR)));
        self::assertEquals($this->party3, $this->orderParties->partyWithRole(RoleInOrder::of(RoleInOrder::PAYER)));

        self::assertEquals(
            $this->orderParties,
            OrderParties::fromArray($this->orderParties->toArray()),
        );
    }

    #[Test]
    public function lookup_single_party_in_role(): void
    {
        $this->expectExceptionObject(new \LogicException('Expected exactly one party with role EXECUTOR, found: 2'));

        $this->orderParties->partyWithRole(RoleInOrder::of(RoleInOrder::EXECUTOR));
    }

    #[Test]
    public function lookup_non_existing_party_in_role(): void
    {
        $this->expectExceptionObject(new \LogicException('No party found with role: PICKUP_AUTHORIZED'));

        $this->orderParties->partyWithRole(RoleInOrder::of(RoleInOrder::PICKUP_AUTHORIZED));
    }

    #[Test]
    public function party_known_only_by_its_role_carries_neither_addresses_nor_identifiers(): void
    {
        $debtor = PartyInOrder::of(
            PartySnapshot::of('52409130-f7d0-4a67-8aa0-04b615fff7d7', 'a debtor'),
            RoleInOrder::of('DEBTOR'),
        );

        $parties = OrderParties::of([$debtor], new AlwaysValidRolePolicy());
        $debtorSnapshot = $parties->partyWithRole(RoleInOrder::of('DEBTOR'))->party();

        self::assertTrue($debtorSnapshot->addresses->isEmpty());
        self::assertTrue($debtorSnapshot->identifiers->isEmpty());
        self::assertEquals($parties, OrderParties::fromArray($parties->toArray()));
    }

    #[Test]
    public function party_carries_every_address_it_was_snapshotted_with(): void
    {
        $party = PartyInOrder::of(
            PartySnapshot::of(
                '52409130-f7d0-4a67-8aa0-04b615fff7d7',
                'a debtor',
                new GeoAddress('a debtor', 'Building 1', 'Main Street 1', 'Berlin', '10117', 'DE'),
            ),
            RoleInOrder::of('DEBTOR'),
        );

        $parties = OrderParties::of([$party], new AlwaysValidRolePolicy());
        $addresses = $parties->partyWithRole(RoleInOrder::of('DEBTOR'))->party()->addresses;

        self::assertSame('Building 1, Main Street 1, 10117 Berlin, DE', (string) $addresses->firstOfType(GeoAddress::TYPE));
        self::assertNull($addresses->firstOfType(EmailAddress::TYPE));
        self::assertEquals($parties, OrderParties::fromArray($parties->toArray()));
    }

    #[Test]
    public function party_carries_every_identifier_it_was_snapshotted_with(): void
    {
        $party = PartyInOrder::of(
            new PartySnapshot(
                '52409130-f7d0-4a67-8aa0-04b615fff7d7',
                'a debtor',
                Addresses::of(new GeoAddress('a debtor', 'Building 1', 'Main Street 1', 'Berlin', '10117', 'DE')),
                Identifiers::of(Identifier::of(Identifier::VAT, '351234567890')),
            ),
            RoleInOrder::of('DEBTOR'),
        );

        $parties = OrderParties::of([$party], new AlwaysValidRolePolicy());
        $identifiers = $parties->partyWithRole(RoleInOrder::of('DEBTOR'))->party()->identifiers;

        self::assertSame('351234567890', (string) $identifiers->firstOfType(Identifier::VAT));
        self::assertNull($identifiers->firstOfType('unknown-type'));
        self::assertEquals($parties, OrderParties::fromArray($parties->toArray()));
    }

    #[Test]
    public function merging_order_parties(): void
    {
        $orderParties1 = OrderParties::of([
            $party1 = PartyInOrder::of(
                PartySnapshot::of('52409130-f7d0-4a67-8aa0-04b615fff7d7', 'party #1'),
                RoleInOrder::of(RoleInOrder::ORDERER),
                RoleInOrder::of(RoleInOrder::EXECUTOR),
            ),
            $party2 = PartyInOrder::of(
                PartySnapshot::of('52409130-f7d0-4a67-8aa0-04b615fff7d7', 'party #2'),
                RoleInOrder::of(RoleInOrder::PAYER),
            ),
        ], new AlwaysValidRolePolicy());

        $orderParties2 = OrderParties::of([
            $party3 = PartyInOrder::of(
                PartySnapshot::of('5837fb54-2b93-4fe8-bd97-7155e5c0f7e3', 'party #3'),
                RoleInOrder::of(RoleInOrder::DELIVERY_CONTACT),
            ),
            $party4 = PartyInOrder::of(
                PartySnapshot::of('5837fb54-2b93-4fe8-bd97-7155e5c0f7e3', 'party #4'),
                RoleInOrder::of(RoleInOrder::ORDERER),
            ),
        ], new AlwaysValidRolePolicy());

        self::assertEquals(
            OrderParties::of([PartyInOrder::of(
                PartySnapshot::of('52409130-f7d0-4a67-8aa0-04b615fff7d7', 'party #1'),
                RoleInOrder::of(RoleInOrder::EXECUTOR),
            ), $party2, $party3, $party4], new AlwaysValidRolePolicy()),
            OrderParties::merge($orderParties1, $orderParties2),
        );
    }
}
