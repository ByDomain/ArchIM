<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Fixture;

use ByDomain\ArchIM\GlobalLocationNumber;
use ByDomain\ArchIM\Party\Address\AddressUseType;
use ByDomain\ArchIM\Party\Address\EmailAddress;
use ByDomain\ArchIM\Party\Address\EmailAddressDetails;
use ByDomain\ArchIM\Party\Address\GeoAddress;
use ByDomain\ArchIM\Party\Address\GeoAddressDetails;
use ByDomain\ArchIM\Party\Address\GLNAddress;
use ByDomain\ArchIM\Party\Address\GLNAddressDetails;
use ByDomain\ArchIM\Party\Capability\Capability;
use ByDomain\ArchIM\Party\Capability\OperatingScope\LocationScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\QuantityScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\SkillLevelScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\TemporalProductScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\TemporalScope;
use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\Organization\OrganizationNameUse;
use ByDomain\ArchIM\Party\PartyRelationship\RelationshipName;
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
use ByDomain\ArchIM\Party\PublishedLanguage\Command\ErasePersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\InvalidateCapability;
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
use ByDomain\ArchIM\Party\RegisteredIdentifier\PassportNumber;
use ByDomain\ArchIM\Party\RegisteredIdentifier\Pesel;
use ByDomain\ArchIM\Party\RegisteredIdentifier\TaxNumber;
use ByDomain\ArchIM\Party\RegisteredIdentifier\TextualRegisteredIdentifier;
use ByDomain\ArchIM\Party\Roles\Client;
use ByDomain\ArchIM\Party\Roles\HeadOffice;
use ByDomain\ArchIM\Party\Roles\PartyRole;
use ByDomain\ArchIM\Party\Roles\Subsidiary;
use ByDomain\ArchIM\Validity;
use ByDomain\ArchIM\ZipCode;
use Ecotone\Lite\Test\FlowTestSupport;

/**
 * Commands that make Party publish every kind of public event, with open and closed validities and every address type.
 * The third party registered is a person whose personal data is erased at the end.
 */
final class EveryPublicEvent
{
    public static function publish(FlowTestSupport $ecotone): void
    {
        $at = new \DateTimeImmutable('2026-11-25T10:15:30.123456+00:00');
        $later = $at->modify('+1 year');
        $person = PartyId::random();
        $company = PartyId::random();
        $persons = $ecotone->getGateway(PersonGateway::class);
        $organizations = $ecotone->getGateway(OrganizationGateway::class);
        $addresses = $ecotone->getGateway(AddressesGateway::class);
        $capabilities = $ecotone->getGateway(CapabilitiesGateway::class);
        $relationships = $ecotone->getGateway(PartyRelationshipGateway::class);

        $persons->register(new RegisterPerson($person, new PersonalData('Jan', 'Kowalski'), $at, [Client::asRole()], [new Pesel('44051401359'), new PassportNumber('AB1234567', Validity::between($at, $later))]));
        $persons->updatePersonalData(new UpdatePersonalData($person, new PersonalData('Jan', 'Nowak'), $at));
        $persons->addRole(new AddRole($person, Subsidiary::asRole(), $at));
        $persons->removeRole(new RemoveRole($person, Subsidiary::asRole(), $at));
        $textual = new TextualRegisteredIdentifier('crm-42', Validity::from($at));
        $persons->addRegisteredIdentifier(new AddRegisteredIdentifier($person, $textual, $at));
        $persons->removeRegisteredIdentifier(new RemoveRegisteredIdentifier($person, $textual, $at));

        $organizations->registerCompany(new RegisterCompany($company, [OrganizationName::of('ACME', OrganizationNameUse::general)], $at, [HeadOffice::asRole()], [new TaxNumber('PL5260250274')]));
        $organizations->setOrganizationName(new DefineOrganizationName($company, OrganizationName::of('ACME sp. z o.o.', OrganizationNameUse::legalForm, Validity::between($at, $later)), $at));

        $addresses->defineAddress(new DefineAddress($person, new EmailAddress(AddressId::random(), $person, EmailAddressDetails::of('jan@example.com'), [AddressUseType::CONTACT]), $at));
        $addresses->defineAddress(new DefineAddress($person, new GLNAddress(AddressId::random(), $person, GLNAddressDetails::of(new GlobalLocationNumber('5901234123457')), [], Validity::from($at)), $at));
        $office = static fn(string $flat): GeoAddress => new GeoAddress(AddressId::random(), $company, new GeoAddressDetails('Office', 'Długa', '1', $flat, 'Kraków', ZipCode::of('31-147'), 'PL'), [AddressUseType::BILLING]);
        $addresses->defineAddress(new DefineAddress($company, $office('2'), $at));
        $addresses->defineAddress(new DefineAddress($company, $office('3'), $at));
        $addresses->removeAddress(new RemoveAddress($person, EmailAddressDetails::of('jan@example.com'), $at));

        $capability = Capability::forParty($company)->type('SERVICE')
            ->withScope(LocationScope::of('PL-MA'))
            ->withScope(QuantityScope::maxPerDay(5))
            ->withScope(new SkillLevelScope('expert', 3))
            ->withScope(new TemporalScope([1, 2, 3, 4, 5], '08:00', '16:00'))
            ->withScope(TemporalProductScope::of('grinders', Validity::between($at, $later)))
            ->validFrom($at)
            ->build();
        $capabilities->addCapability(new AddCapability($company, $capability, $at));
        $capabilities->invalidateCapability(new InvalidateCapability($company, $capability->id, $later, $at));

        $erased = PartyId::random();
        $persons->register(new RegisterPerson($erased, new PersonalData('Ewa', 'Zapomniana'), $at, [], [new Pesel('85010112345')]));
        $addresses->defineAddress(new DefineAddress($erased, new EmailAddress(AddressId::random(), $erased, EmailAddressDetails::of('ewa@example.com'), [AddressUseType::CONTACT]), $at));
        $persons->erasePersonalData(new ErasePersonalData($erased, $at));

        $relationship = PartyRelationshipId::random();
        $relationships->addPartyRelationship(new AddPartyRelationship($relationship, PartyRole::of($person, Client::asRole()), PartyRole::of($company, HeadOffice::asRole()), RelationshipName::of('customer of'), Validity::from($at), $at));
        $relationships->invalidatePartyRelationship(new InvalidatePartyRelationship($relationship, $later, $at));
    }
}
