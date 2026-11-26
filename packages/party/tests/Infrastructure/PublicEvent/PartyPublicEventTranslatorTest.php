<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\PublicEvent;

use ByDomain\ArchIM\FlowTestSupportMother;
use ByDomain\ArchIM\GlobalLocationNumber;
use ByDomain\ArchIM\Messaging\PublicEvent;
use ByDomain\ArchIM\Messaging\PublicEventPayload;
use ByDomain\ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy;
use ByDomain\ArchIM\Party\Address\AddressDefiningPolicy\AlwaysAllowAddressDefiningPolicy;
use ByDomain\ArchIM\Party\Address\AddressUseType;
use ByDomain\ArchIM\Party\Address\EmailAddress;
use ByDomain\ArchIM\Party\Address\EmailAddressDetails;
use ByDomain\ArchIM\Party\Address\GeoAddress;
use ByDomain\ArchIM\Party\Address\GeoAddressDetails;
use ByDomain\ArchIM\Party\Address\GLNAddress;
use ByDomain\ArchIM\Party\Address\GLNAddressDetails;
use ByDomain\ArchIM\Party\Capability\Capability;
use ByDomain\ArchIM\Party\Capability\CapabilityDefiningPolicy\AlwaysAllowCapabilityDefiningPolicy;
use ByDomain\ArchIM\Party\Capability\CapabilityDefiningPolicy\CapabilityDefiningPolicy;
use ByDomain\ArchIM\Party\Capability\OperatingScope\ProductScope;
use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\Organization\OrganizationNameUse;
use ByDomain\ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\AlwaysAllowPartyRelationshipDefiningPolicy;
use ByDomain\ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\PartyRelationshipDefiningPolicy;
use ByDomain\ArchIM\Party\PartyRelationship\RelationshipName;
use ByDomain\ArchIM\Party\PartyServices;
use ByDomain\ArchIM\Party\Person\PersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressesGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\CapabilitiesGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddCapability;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddPartyRelationship;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRole;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\DefineAddress;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\DefineOrganizationName;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\InvalidateCapability;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\InvalidateOrganizationName;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\InvalidatePartyRelationship;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RegisterCompany;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RegisterPerson;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveAddress;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveRole;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\UpdatePersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\OrganizationGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyRelationshipGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use ByDomain\ArchIM\Party\PublishedLanguage\PersonGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent as Public_;
use ByDomain\ArchIM\Party\RegisteredIdentifier\PassportNumber;
use ByDomain\ArchIM\Party\RegisteredIdentifier\Pesel;
use ByDomain\ArchIM\Party\Roles\Client;
use ByDomain\ArchIM\Party\Roles\HeadOffice;
use ByDomain\ArchIM\Party\Roles\PartyRole;
use ByDomain\ArchIM\Party\Roles\Role;
use ByDomain\ArchIM\Party\Roles\Subsidiary;
use ByDomain\ArchIM\Validity;
use ByDomain\ArchIM\ZipCode;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PartyPublicEventTranslatorTest extends TestCase
{
    private const string AT = '2026-11-24 10:00:00';

    #[Test]
    public function a_person_is_published_with_roles_and_identifiers_given_at_registration(): void
    {
        $ecotone = $this->bootstrap();
        $partyId = PartyId::random();
        $passport = new PassportNumber('AB123', Validity::between(new \DateTimeImmutable('2020-01-01'), new \DateTimeImmutable('2030-01-01')));

        $ecotone->sendCommandWithRoutingKey(PersonGateway::REGISTER_PERSON, new RegisterPerson(
            partyId: $partyId,
            personalData: PersonalData::from('John', 'Smith'),
            registeredAt: $this->at(),
            roles: [new Role(new Client())],
            registeredIdentifiers: [new Pesel('90010112345'), $passport],
        ));

        self::assertEquals(
            [new Public_\PersonRegistered(
                id: (string) $partyId,
                version: 1,
                firstName: 'John',
                lastName: 'Smith',
                roles: ['client'],
                registeredIdentifiers: [
                    ['type' => 'PESEL', 'value' => '90010112345', 'validFrom' => null, 'validTo' => null],
                    ['type' => 'PASSPORT', 'value' => 'AB123', 'validFrom' => new \DateTimeImmutable('2020-01-01'), 'validTo' => new \DateTimeImmutable('2030-01-01')],
                ],
                registeredAt: $this->at(),
            )],
            $this->published($ecotone),
        );
    }

    #[Test]
    public function later_changes_of_a_person_carry_the_next_versions_of_the_party(): void
    {
        $ecotone = $this->bootstrap();
        $partyId = PartyId::random();
        $client = new Role(new Client());
        $pesel = new Pesel('90010112345');
        $ecotone->sendCommandWithRoutingKey(PersonGateway::REGISTER_PERSON, new RegisterPerson($partyId, PersonalData::from('John', 'Smith'), $this->at()));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(PersonGateway::UPDATE_PERSONAL_DATA, new UpdatePersonalData($partyId, PersonalData::from('Jane', 'Smith'), $this->at()));
        $ecotone->sendCommandWithRoutingKey(PersonGateway::ADD_ROLE, new AddRole($partyId, $client, $this->at()));
        $ecotone->sendCommandWithRoutingKey(PersonGateway::REMOVE_ROLE, new RemoveRole($partyId, $client, $this->at()));
        $ecotone->sendCommandWithRoutingKey(PersonGateway::ADD_REGISTERED_IDENTIFIER, new AddRegisteredIdentifier($partyId, $pesel, $this->at()));
        $ecotone->sendCommandWithRoutingKey(PersonGateway::REMOVE_REGISTERED_IDENTIFIER, new RemoveRegisteredIdentifier($partyId, $pesel, $this->at()));

        $id = (string) $partyId;
        self::assertEquals(
            [
                new Public_\PersonalDataUpdated($id, 2, 'Jane', 'Smith', $this->at()),
                new Public_\RoleAdded($id, 3, 'client', $this->at()),
                new Public_\RoleRemoved($id, 4, 'client', $this->at()),
                new Public_\RegisteredIdentifierAdded($id, 5, 'PESEL', '90010112345', null, null, $this->at()),
                new Public_\RegisteredIdentifierRemoved($id, 6, 'PESEL', '90010112345', $this->at()),
            ],
            $this->published($ecotone),
        );
    }

    #[Test]
    public function every_change_of_an_organization_name_is_published_as_the_name_as_it_is_now(): void
    {
        $ecotone = $this->bootstrap();
        $partyId = PartyId::random();
        $id = (string) $partyId;

        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::REGISTER_ORGANIZATION, new RegisterCompany(
            partyId: $partyId,
            organizationNames: [OrganizationName::of('Acme', OrganizationNameUse::general)],
            registeredAt: $this->at(),
        ));
        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::SET_ORGANIZATION_NAME, new DefineOrganizationName(
            $partyId,
            OrganizationName::of('Acme Sp. z o.o.', OrganizationNameUse::legalForm, Validity::from(new \DateTimeImmutable('2026-01-01'))),
            $this->at(),
        ));
        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::SET_ORGANIZATION_NAME, new DefineOrganizationName(
            $partyId,
            OrganizationName::of('Acme Group', OrganizationNameUse::general),
            $this->at(),
        ));
        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::INVALIDATE_ORGANIZATION_NAME, new InvalidateOrganizationName(
            $partyId,
            OrganizationNameUse::legalForm,
            validTo: new \DateTimeImmutable('2026-12-31'),
            invalidatedAt: $this->at(),
        ));

        self::assertEquals(
            [
                new Public_\OrganizationRegistered(
                    id: $id,
                    version: 1,
                    names: [['name' => 'Acme', 'use' => 'general', 'validFrom' => null, 'validTo' => null]],
                    roles: [],
                    registeredIdentifiers: [],
                    registeredAt: $this->at(),
                ),
                new Public_\OrganizationNameChanged($id, 2, 'legalForm', 'Acme Sp. z o.o.', new \DateTimeImmutable('2026-01-01'), null, $this->at()),
                new Public_\OrganizationNameChanged($id, 3, 'general', 'Acme Group', null, null, $this->at()),
                new Public_\OrganizationNameChanged($id, 4, 'legalForm', 'Acme Sp. z o.o.', new \DateTimeImmutable('2026-01-01'), new \DateTimeImmutable('2026-12-31'), $this->at()),
            ],
            $this->published($ecotone),
        );
    }

    #[Test]
    public function a_relationship_is_published_with_its_own_id_and_both_ends(): void
    {
        $ecotone = $this->bootstrap();
        $relationshipId = PartyRelationshipId::random();
        $from = new PartyRole(PartyId::random(), new Role(new Subsidiary()));
        $to = new PartyRole(PartyId::random(), new Role(new HeadOffice()));

        $ecotone->sendCommandWithRoutingKey(PartyRelationshipGateway::ADD_PARTY_RELATIONSHIP, new AddPartyRelationship(
            $relationshipId,
            $from,
            $to,
            RelationshipName::of('subsidiary-of'),
            Validity::from(new \DateTimeImmutable('2026-01-01')),
            $this->at(),
        ));
        $ecotone->sendCommandWithRoutingKey(PartyRelationshipGateway::INVALIDATE_PARTY_RELATIONSHIP, new InvalidatePartyRelationship(
            $relationshipId,
            validTo: new \DateTimeImmutable('2026-06-30'),
            invalidatedAt: $this->at(),
        ));

        $id = (string) $relationshipId;
        $ends = [(string) $from->partyId, 'subsidiary', (string) $to->partyId, 'head-office'];
        self::assertEquals(
            [
                new Public_\RelationshipAdded($id, 1, 'subsidiary-of', ...$ends, validFrom: new \DateTimeImmutable('2026-01-01'), validTo: null, addedAt: $this->at()),
                new Public_\RelationshipInvalidated($id, 2, 'subsidiary-of', ...$ends, validTo: new \DateTimeImmutable('2026-06-30'), invalidatedAt: $this->at()),
            ],
            $this->published($ecotone),
        );
    }

    #[Test]
    public function addresses_of_every_type_are_published_with_their_details(): void
    {
        $ecotone = $this->bootstrap();
        $partyId = PartyId::random();
        $email = new EmailAddress(AddressId::random(), $partyId, EmailAddressDetails::of('john@example.com'), [AddressUseType::CONTACT]);
        $geo = new GeoAddress(AddressId::random(), $partyId, GeoAddressDetails::from('Acme', 'Main', '10', '2A', 'Kraków', ZipCode::of('30-001'), 'pl'), [AddressUseType::BILLING]);
        $gln = new GLNAddress(AddressId::random(), $partyId, GLNAddressDetails::of(new GlobalLocationNumber('1111111111111')), []);

        foreach ([$email, $geo, $gln] as $address) {
            $ecotone->sendCommandWithRoutingKey(AddressesGateway::DEFINE_ADDRESS, new DefineAddress($partyId, $address, $this->at()));
        }
        $ecotone->sendCommandWithRoutingKey(AddressesGateway::REMOVE_ADDRESS, new RemoveAddress($partyId, $gln->addressDetails(), $this->at()));

        $id = (string) $partyId;
        self::assertEquals(
            [
                new Public_\AddressDefined($id, 1, $id, (string) $email->id(), 'EMAIL', ['CONTACT'], ['email' => 'john@example.com'], null, null, $this->at()),
                new Public_\AddressDefined($id, 2, $id, (string) $geo->id(), 'GEO', ['BILLING'], ['name' => 'Acme', 'street' => 'Main', 'building' => '10', 'flat' => '2A', 'city' => 'Kraków', 'zip' => '30-001', 'country' => 'pl'], null, null, $this->at()),
                new Public_\AddressDefined($id, 3, $id, (string) $gln->id(), 'GLN', [], ['gln' => '1111111111111'], null, null, $this->at()),
                new Public_\AddressRemoved($id, 4, $id, (string) $gln->id(), 'GLN', $this->at()),
            ],
            $this->published($ecotone),
        );
    }

    #[Test]
    public function a_capability_is_published_with_its_scopes_and_its_business_end(): void
    {
        $ecotone = $this->bootstrap();
        $partyId = PartyId::random();
        $capability = Capability::forParty($partyId)->type('service.coffee-machines')->withScope(ProductScope::of('grinder'))->build();

        $ecotone->getGateway(CapabilitiesGateway::class)->addCapability(new AddCapability($partyId, $capability, $this->at()));
        $ecotone->getGateway(CapabilitiesGateway::class)->invalidateCapability(new InvalidateCapability($partyId, $capability->id, new \DateTimeImmutable('2026-12-31'), $this->at()));

        $id = (string) $partyId;
        self::assertEquals(
            [
                new Public_\CapabilityAdded($id, 1, $id, (string) $capability->id, 'service.coffee-machines', [['scopeType' => 'PRODUCT', 'data' => ['products' => ['grinder']]]], null, null, $this->at()),
                new Public_\CapabilityInvalidated($id, 2, $id, (string) $capability->id, new \DateTimeImmutable('2026-12-31'), $this->at()),
            ],
            $this->published($ecotone),
        );
    }

    #[Test]
    public function every_public_event_of_party_is_plain_json(): void
    {
        $ecotone = $this->bootstrap();
        $partyId = PartyId::random();
        $ecotone->sendCommandWithRoutingKey(PersonGateway::REGISTER_PERSON, new RegisterPerson($partyId, PersonalData::from('John', 'Smith'), $this->at(), registeredIdentifiers: [new Pesel('90010112345')]));

        self::assertSame(
            [
                'id' => (string) $partyId,
                'version' => 1,
                'firstName' => 'John',
                'lastName' => 'Smith',
                'roles' => [],
                'registeredIdentifiers' => [['type' => 'PESEL', 'value' => '90010112345', 'validFrom' => null, 'validTo' => null]],
                'registeredAt' => '2026-11-24T10:00:00.000000+00:00',
            ],
            PublicEventPayload::toArray($this->published($ecotone)[0]),
        );
    }

    /** @return list<PublicEvent> */
    private function published(FlowTestSupport $ecotone): array
    {
        return array_values(array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof PublicEvent));
    }

    private function at(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::AT);
    }

    private function bootstrap(): FlowTestSupport
    {
        return FlowTestSupportMother::createBuilder()
            ->withClassesToResolve(PartyServices::modelClasses())
            ->withContainer([
                ...PartyServices::all(),
                AddressDefiningPolicy::class => new AlwaysAllowAddressDefiningPolicy(),
                CapabilityDefiningPolicy::class => new AlwaysAllowCapabilityDefiningPolicy(),
                PartyRelationshipDefiningPolicy::class => new AlwaysAllowPartyRelationshipDefiningPolicy(),
            ])
            ->withInMemoryEventSourcedRepository()
            ->build()
        ;
    }
}
