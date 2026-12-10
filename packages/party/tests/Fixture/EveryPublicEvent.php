<?php

declare(strict_types=1);

namespace ArchIM\Party\Fixture;

use ArchIM\GlobalLocationNumber;
use ArchIM\Party\Address\AddressUseType;
use ArchIM\Party\Address\EmailAddress;
use ArchIM\Party\Address\EmailAddressDetails;
use ArchIM\Party\Address\GeoAddress;
use ArchIM\Party\Address\GeoAddressDetails;
use ArchIM\Party\Address\GLNAddress;
use ArchIM\Party\Address\GLNAddressDetails;
use ArchIM\Party\Capability\Capability;
use ArchIM\Party\Capability\OperatingScope\LocationScope;
use ArchIM\Party\Capability\OperatingScope\QuantityScope;
use ArchIM\Party\Capability\OperatingScope\SkillLevelScope;
use ArchIM\Party\Capability\OperatingScope\TemporalProductScope;
use ArchIM\Party\Capability\OperatingScope\TemporalScope;
use ArchIM\Party\Organization\OrganizationName;
use ArchIM\Party\Organization\OrganizationNameUse;
use ArchIM\Party\PartyRelationship\RelationshipName;
use ArchIM\Party\Person\PersonalData;
use ArchIM\Party\PublishedLanguage\AddressesGateway;
use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\CapabilitiesGateway;
use ArchIM\Party\PublishedLanguage\Command\AddCapability;
use ArchIM\Party\PublishedLanguage\Command\AddPartyRelationship;
use ArchIM\Party\PublishedLanguage\Command\AddRegisteredIdentifier;
use ArchIM\Party\PublishedLanguage\Command\AddRole;
use ArchIM\Party\PublishedLanguage\Command\DefineAddress;
use ArchIM\Party\PublishedLanguage\Command\DefineOrganizationName;
use ArchIM\Party\PublishedLanguage\Command\ErasePersonalData;
use ArchIM\Party\PublishedLanguage\Command\InvalidateCapability;
use ArchIM\Party\PublishedLanguage\Command\InvalidatePartyRelationship;
use ArchIM\Party\PublishedLanguage\Command\RegisterCompany;
use ArchIM\Party\PublishedLanguage\Command\RegisterPerson;
use ArchIM\Party\PublishedLanguage\Command\RemoveAddress;
use ArchIM\Party\PublishedLanguage\Command\RemoveRegisteredIdentifier;
use ArchIM\Party\PublishedLanguage\Command\RemoveRole;
use ArchIM\Party\PublishedLanguage\Command\UpdatePersonalData;
use ArchIM\Party\PublishedLanguage\OrganizationGateway;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\PublishedLanguage\PartyRelationshipGateway;
use ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use ArchIM\Party\PublishedLanguage\PersonGateway;
use ArchIM\Party\RegisteredIdentifier\PassportNumber;
use ArchIM\Party\RegisteredIdentifier\Pesel;
use ArchIM\Party\RegisteredIdentifier\TaxNumber;
use ArchIM\Party\RegisteredIdentifier\TextualRegisteredIdentifier;
use ArchIM\Party\Roles\Client;
use ArchIM\Party\Roles\HeadOffice;
use ArchIM\Party\Roles\PartyRole;
use ArchIM\Party\Roles\Subsidiary;
use ArchIM\Validity;
use ArchIM\ZipCode;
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

        $email = AddressId::random();
        $addresses->defineAddress(new DefineAddress($person, new EmailAddress($email, $person, EmailAddressDetails::of('jan@example.com'), [AddressUseType::CONTACT]), $at));
        $addresses->defineAddress(new DefineAddress($person, new GLNAddress(AddressId::random(), $person, GLNAddressDetails::of(new GlobalLocationNumber('5901234123457')), [], Validity::from($at)), $at));
        $officeId = AddressId::random();
        $office = static fn(string $flat): GeoAddress => new GeoAddress($officeId, $company, new GeoAddressDetails('Office', 'Długa', '1', $flat, 'Kraków', ZipCode::of('31-147'), 'PL'), [AddressUseType::BILLING]);
        $addresses->defineAddress(new DefineAddress($company, $office('2'), $at));
        $addresses->defineAddress(new DefineAddress($company, $office('3'), $at));
        $addresses->removeAddress(new RemoveAddress($person, $email, $at));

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
