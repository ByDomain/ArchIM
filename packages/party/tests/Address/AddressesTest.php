<?php

declare(strict_types=1);

namespace ArchIM\Party\Address;

use ArchIM\GlobalLocationNumber;
use ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy;
use ArchIM\Party\Address\AddressDefiningPolicy\AlwaysAllowAddressDefiningPolicy;
use ArchIM\Party\Address\AddressDefiningPolicy\NoDuplicateAddressesPolicy;
use ArchIM\Party\Addresses;
use ArchIM\Party\Event\EmailAddressDefined;
use ArchIM\Party\Event\GeoAddressDefined;
use ArchIM\Party\Event\GeoAddressUpdated;
use ArchIM\Party\Event\GLNAddressDefined;
use ArchIM\Party\Event\GLNAddressRemoved;
use ArchIM\Party\PartyServices;
use ArchIM\Party\PrivateEvents;
use ArchIM\Party\PublishedLanguage\AddressesGateway;
use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\Command\DefineAddress;
use ArchIM\Party\PublishedLanguage\Command\RemoveAddress;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Testing\FlowTestSupportMother;
use ArchIM\Validity;
use ArchIM\ZipCode;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A party's addresses, each identified by the id its client chose. */
final class AddressesTest extends TestCase
{
    private const string FIXED_TIME = '2026-04-19T10:00:00+00:00';

    #[Test]
    public function an_address_is_defined_under_its_id(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $gln = self::gln($partyId, AddressId::random(), '1111111111111');

        $this->define($ecotone, $gln);

        self::assertEquals(
            [new GLNAddressDefined($gln->id(), $partyId, GLNAddressDetails::of(new GlobalLocationNumber('1111111111111')), [], Validity::always(), self::at())],
            PrivateEvents::recordedBy($ecotone),
        );
    }

    #[Test]
    public function a_party_has_as_many_addresses_of_a_kind_as_it_needs(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $billing = self::geo($partyId, AddressId::random(), 'Długa', [AddressUseType::BILLING]);
        $shipping = self::geo($partyId, AddressId::random(), 'Krótka', [AddressUseType::SHIPPING]);

        $this->define($ecotone, $billing);
        $this->define($ecotone, $shipping);

        self::assertEquals(
            [
                new GeoAddressDefined($billing->id(), $partyId, $billing->addressDetails(), [AddressUseType::BILLING], Validity::always(), self::at()),
                new GeoAddressDefined($shipping->id(), $partyId, $shipping->addressDetails(), [AddressUseType::SHIPPING], Validity::always(), self::at()),
            ],
            PrivateEvents::recordedBy($ecotone),
        );
        self::assertCount(2, $ecotone->getAggregate(Addresses::class, $partyId)->asArray());
    }

    /** @return iterable<string, array{\Closure(PartyId, AddressId): Address}> */
    public static function changes(): iterable
    {
        yield 'the details' => [static fn(PartyId $party, AddressId $id): Address => self::geo($party, $id, 'Krótka', [AddressUseType::BILLING])];
        yield 'the use types' => [static fn(PartyId $party, AddressId $id): Address => self::geo($party, $id, 'Długa', [AddressUseType::BILLING, AddressUseType::MAILING])];
        yield 'the validity' => [static fn(PartyId $party, AddressId $id): Address => self::geo($party, $id, 'Długa', [AddressUseType::BILLING], Validity::from(new \DateTimeImmutable('2026-05-01T00:00:00+00:00')))];
    }

    /** @param \Closure(PartyId, AddressId): Address $changed */
    #[Test]
    #[DataProvider('changes')]
    public function an_address_defined_again_with_a_change_is_updated_under_its_id(\Closure $changed): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $id = AddressId::random();
        $this->define($ecotone, self::geo($partyId, $id, 'Długa', [AddressUseType::BILLING]));
        PrivateEvents::recordedBy($ecotone);
        $address = $changed($partyId, $id);

        $this->define($ecotone, $address);

        self::assertEquals(
            [new GeoAddressUpdated($id, $partyId, $address->addressDetails(), $address->useTypes(), $address->validity(), self::at())],
            PrivateEvents::recordedBy($ecotone),
        );
    }

    /** @return iterable<string, array{list<AddressUseType>, list<AddressUseType>}> */
    public static function sameUsesInAnotherOrder(): iterable
    {
        yield 'held in order' => [[AddressUseType::BILLING, AddressUseType::MAILING], [AddressUseType::MAILING, AddressUseType::BILLING]];
        yield 'held out of order' => [[AddressUseType::MAILING, AddressUseType::BILLING], [AddressUseType::BILLING, AddressUseType::MAILING]];
    }

    /**
     * @param list<AddressUseType> $held
     * @param list<AddressUseType> $sent
     */
    #[Test]
    #[DataProvider('sameUsesInAnotherOrder')]
    public function an_address_defined_again_as_it_is_records_nothing_whatever_the_order_of_its_use_types(array $held, array $sent): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $id = AddressId::random();
        $this->define($ecotone, self::geo($partyId, $id, 'Długa', $held));
        PrivateEvents::recordedBy($ecotone);

        $this->define($ecotone, self::geo($partyId, $id, 'Długa', $sent));

        self::assertSame([], PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function an_address_holds_each_use_once(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $id = AddressId::random();

        $this->define($ecotone, self::geo($partyId, $id, 'Długa', [AddressUseType::BILLING, AddressUseType::MAILING, AddressUseType::BILLING]));
        self::assertEquals([AddressUseType::BILLING, AddressUseType::MAILING], PrivateEvents::recordedBy($ecotone)[0]->useTypes);

        $this->define($ecotone, self::geo($partyId, $id, 'Długa', [AddressUseType::BILLING, AddressUseType::MAILING]));
        self::assertSame([], PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function an_address_keeps_its_kind(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $id = AddressId::random();
        $this->define($ecotone, self::email($partyId, $id, 'jan@example.com'));

        $this->expectExceptionObject(new \DomainException(\sprintf('Address %s is of another kind', $id)));
        $this->define($ecotone, self::gln($partyId, $id, '1111111111111'));
    }

    #[Test]
    public function the_same_details_under_another_id_are_refused_by_default(): void
    {
        $ecotone = $this->bootstrapEcotone(new NoDuplicateAddressesPolicy());
        $partyId = PartyId::random();
        $this->define($ecotone, self::email($partyId, AddressId::random(), 'jan@example.com'));
        $other = AddressId::random();

        $this->expectExceptionObject(new \DomainException(\sprintf("Address %s is not allowed alongside the party's other addresses", $other)));
        $this->define($ecotone, self::email($partyId, $other, 'jan@example.com'));
    }

    #[Test]
    public function an_address_changed_to_the_details_of_another_is_refused_by_default(): void
    {
        $ecotone = $this->bootstrapEcotone(new NoDuplicateAddressesPolicy());
        $partyId = PartyId::random();
        $id = AddressId::random();
        $this->define($ecotone, self::email($partyId, AddressId::random(), 'jan@example.com'));
        $this->define($ecotone, self::email($partyId, $id, 'biuro@example.com'));

        $this->expectException(\DomainException::class);
        $this->define($ecotone, self::email($partyId, $id, 'jan@example.com'));
    }

    #[Test]
    public function the_first_address_is_refused_when_the_policy_refuses_it(): void
    {
        $ecotone = $this->bootstrapEcotone(new class implements AddressDefiningPolicy {
            public function isAddressDefinitionAllowedFor(array $addresses, Address $address): bool
            {
                return false;
            }
        });

        $this->expectException(\DomainException::class);
        $this->define($ecotone, self::email(PartyId::random(), AddressId::random(), 'jan@example.com'));
    }

    #[Test]
    public function the_policy_sees_the_party_s_other_addresses_but_not_the_one_changed(): void
    {
        $policy = new class implements AddressDefiningPolicy {
            /** @var list<list<string>> */
            public array $others = [];

            public function isAddressDefinitionAllowedFor(array $addresses, Address $address): bool
            {
                $this->others[] = array_map(static fn(Address $other): string => (string) $other->id(), $addresses);

                return true;
            }
        };
        $ecotone = $this->bootstrapEcotone($policy);
        $partyId = PartyId::random();
        $gln = self::gln($partyId, AddressId::random(), '1111111111111');
        $id = AddressId::random();
        $this->define($ecotone, $gln);
        $this->define($ecotone, self::geo($partyId, $id, 'Długa', []));

        $this->define($ecotone, self::geo($partyId, $id, 'Krótka', []));

        self::assertSame([[], [(string) $gln->id()], [(string) $gln->id()]], $policy->others);
    }

    #[Test]
    public function an_address_is_removed_by_its_id_and_the_others_stay(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $removed = self::gln($partyId, AddressId::random(), '1111111111111');
        $kept = self::gln($partyId, AddressId::random(), '2222222222222');
        $this->define($ecotone, $removed);
        $this->define($ecotone, $kept);
        PrivateEvents::recordedBy($ecotone);

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::REMOVE_ADDRESS, new RemoveAddress($partyId, $removed->id(), self::at()));

        self::assertEquals([new GLNAddressRemoved($removed->id(), $partyId, self::at())], PrivateEvents::recordedBy($ecotone));
        self::assertEquals([$kept->id()], array_map(static fn(Address $address): AddressId => $address->id(), $ecotone->getAggregate(Addresses::class, $partyId)->asArray()));
    }

    #[Test]
    public function removing_an_address_the_party_does_not_have_records_nothing(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::REMOVE_ADDRESS, new RemoveAddress($partyId, AddressId::random(), self::at()));
        $this->define($ecotone, self::email($partyId, AddressId::random(), 'jan@example.com'));
        PrivateEvents::recordedBy($ecotone);

        $ecotone->sendCommandWithRoutingKey(AddressesGateway::REMOVE_ADDRESS, new RemoveAddress($partyId, AddressId::random(), self::at()));

        self::assertSame([], PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function a_removed_address_can_be_defined_again_under_its_id(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $email = self::email($partyId, AddressId::random(), 'jan@example.com');
        $this->define($ecotone, $email);
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::REMOVE_ADDRESS, new RemoveAddress($partyId, $email->id(), self::at()));
        PrivateEvents::recordedBy($ecotone);

        $this->define($ecotone, $email);

        self::assertEquals([new EmailAddressDefined($email->id(), $partyId, $email->addressDetails(), [], Validity::always(), self::at())], PrivateEvents::recordedBy($ecotone));
    }

    private function define(FlowTestSupport $ecotone, Address $address): void
    {
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($address->partyId(), $address, self::at()));
    }

    private static function at(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::FIXED_TIME);
    }

    private static function gln(PartyId $partyId, AddressId $id, string $value): GLNAddress
    {
        return new GLNAddress($id, $partyId, GLNAddressDetails::of(new GlobalLocationNumber($value)), []);
    }

    private static function email(PartyId $partyId, AddressId $id, string $value): EmailAddress
    {
        return new EmailAddress($id, $partyId, EmailAddressDetails::of($value), []);
    }

    /** @param list<AddressUseType> $useTypes */
    private static function geo(PartyId $partyId, AddressId $id, string $street, array $useTypes, ?Validity $validity = null): GeoAddress
    {
        return new GeoAddress($id, $partyId, GeoAddressDetails::from('Office', $street, '1', '2', 'Kraków', ZipCode::of('31-147'), 'PL'), $useTypes, $validity);
    }

    private function bootstrapEcotone(?AddressDefiningPolicy $policy = null): FlowTestSupport
    {
        return FlowTestSupportMother::createBuilder()
            ->withClassesToResolve([
                Addresses::class,
                ...PartyServices::modelClasses(),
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
