<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure\ReadModel;

use ArchIM\GlobalLocationNumber;
use ArchIM\Party\Address\AddressType;
use ArchIM\Party\Address\AddressUseType;
use ArchIM\Party\Address\EmailAddress;
use ArchIM\Party\Address\EmailAddressDetails;
use ArchIM\Party\Address\GLNAddress;
use ArchIM\Party\Address\GLNAddressDetails;
use ArchIM\Party\Infrastructure\PartyDatabase;
use ArchIM\Party\Organization\OrganizationName;
use ArchIM\Party\Organization\OrganizationNameUse;
use ArchIM\Party\PartyRelationship\RelationshipName;
use ArchIM\Party\Person\PersonalData;
use ArchIM\Party\PublishedLanguage\AddressesGateway;
use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\Command\AddPartyRelationship;
use ArchIM\Party\PublishedLanguage\Command\AddRegisteredIdentifier;
use ArchIM\Party\PublishedLanguage\Command\AddRole;
use ArchIM\Party\PublishedLanguage\Command\DefineAddress;
use ArchIM\Party\PublishedLanguage\Command\DefineOrganizationName;
use ArchIM\Party\PublishedLanguage\Command\InvalidateOrganizationName;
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
use ArchIM\Party\ReadModel\AddressRecord;
use ArchIM\Party\ReadModel\FindAddresses;
use ArchIM\Party\ReadModel\FindAddressesByType;
use ArchIM\Party\ReadModel\FindAddressesByUseType;
use ArchIM\Party\ReadModel\FindPartiesByRegisteredIdentifier;
use ArchIM\Party\ReadModel\FindPartiesRelationships;
use ArchIM\Party\ReadModel\FindPartyRelationships;
use ArchIM\Party\ReadModel\FindRelationships;
use ArchIM\Party\ReadModel\PartyKind;
use ArchIM\Party\ReadModel\PartyName;
use ArchIM\Party\ReadModel\PartyQueriesGateway;
use ArchIM\Party\ReadModel\PartyRelationshipRecord;
use ArchIM\Party\ReadModel\PartySummary;
use ArchIM\Party\ReadModel\RegisteredIdentifierRecord;
use ArchIM\Party\ReadModel\SearchPartiesByName;
use ArchIM\Party\RegisteredIdentifier\Pesel;
use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierType;
use ArchIM\Party\RegisteredIdentifier\TaxNumber;
use ArchIM\Party\Roles\Client;
use ArchIM\Party\Roles\HeadOffice;
use ArchIM\Party\Roles\PartyRole;
use ArchIM\Party\Roles\Role;
use ArchIM\Party\Roles\Subsidiary;
use ArchIM\Validity;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The read side on real PostgreSQL: the projections are kept by the commands, the queries answer from them. Names are
 * made unique per test, because the test database is shared by every run.
 */
#[Group('integration')]
final class DbalPartyQueriesIntegrationTest extends TestCase
{
    private FlowTestSupport $ecotone;
    private string $unique;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        PartyDatabase::requireDatabase($this);

        $this->ecotone = PartyDatabase::bootstrap();
        $this->unique = bin2hex(random_bytes(6));
        $this->now = new \DateTimeImmutable('2026-11-25T12:00:00+00:00');
    }

    /** The HTTP API lists the addresses of a party that has none yet, before their projection ever ran. */
    #[Test]
    public function the_module_s_migration_creates_the_addresses_table(): void
    {
        PartyDatabase::connection()->executeStatement('DROP TABLE IF EXISTS ' . AddressesProjection::TABLE);

        PartyDatabase::migrate();

        self::assertSame([], $this->queries()->addresses(new FindAddresses(PartyId::random())));
    }

    /** The HTTP API lists the relationships of a party that has none yet, before their projection ever ran. */
    #[Test]
    public function the_module_s_migration_creates_the_relationships_table(): void
    {
        PartyDatabase::connection()->executeStatement('DROP TABLE IF EXISTS ' . RelationshipsProjection::TABLE);

        PartyDatabase::migrate();

        self::assertSame([], $this->queries()->relationships(new FindRelationships(PartyId::random())));
    }

    #[Test]
    public function a_party_reads_back_as_it_is_now(): void
    {
        $person = PartyId::random();
        $pesel = new Pesel('9' . random_int(1000000000, 9999999999));
        $this->persons()->register(new RegisterPerson($person, new PersonalData('Jan', 'Kowalski' . $this->unique), $this->now, [Client::asRole()], [$pesel]));
        $this->persons()->updatePersonalData(new UpdatePersonalData($person, new PersonalData('Jan', 'Nowak' . $this->unique), $this->now));
        $this->persons()->addRole(new AddRole($person, Subsidiary::asRole(), $this->now));
        $this->persons()->removeRole(new RemoveRole($person, Client::asRole(), $this->now));

        $party = $this->queries()->party($person);

        self::assertNotNull($party);
        self::assertSame(PartyKind::PERSON, $party->kind);
        self::assertSame('Nowak' . $this->unique, $party->lastName);
        self::assertEquals([new PartyName('Jan Nowak' . $this->unique, PartyName::PERSON_USE)], $party->names);
        self::assertSame([(string) Subsidiary::asRole()], $party->roles);
        self::assertEquals([new RegisteredIdentifierRecord('PESEL', (string) $pesel)], $party->registeredIdentifiers);
        self::assertEquals($this->now, $party->registeredAt);
        self::assertNull($this->queries()->party(PartyId::random()));
    }

    #[Test]
    public function parties_are_searched_by_a_part_of_any_name_valid_at_the_moment(): void
    {
        $person = PartyId::random();
        $company = PartyId::random();
        $this->persons()->register(new RegisterPerson($person, new PersonalData('Anna', 'Kowalska-' . $this->unique), $this->now));
        $this->organizations()->registerCompany(new RegisterCompany($company, [
            OrganizationName::of('Kowalska-' . $this->unique . ' Serwis', OrganizationNameUse::general),
            OrganizationName::of('Serwis ' . $this->unique . ' sp. z o.o.', OrganizationNameUse::legalForm, Validity::from($this->now)),
        ], $this->now, [HeadOffice::asRole()]));

        self::assertEquals(
            [new PartySummary($person, PartyKind::PERSON, 'Anna Kowalska-' . $this->unique, []), new PartySummary($company, PartyKind::ORGANIZATION, 'Kowalska-' . $this->unique . ' Serwis', [(string) HeadOffice::asRole()])],
            $this->search('KOWALSKA-' . $this->unique),
            'case-insensitive, persons and organizations, ordered by name',
        );
        self::assertEquals([$company], $this->ids($this->search($this->unique . ' sp. z o.o.', validAt: $this->now)), 'a legal form name matches');
        self::assertSame([], $this->search($this->unique . ' sp. z o.o.', validAt: $this->now->modify('-1 day')), 'not before the name is valid');
        self::assertEquals([$person], $this->ids($this->search($this->unique, PartyKind::PERSON)), 'by kind');
        self::assertSame([], $this->search($this->unique . '%'), 'LIKE wildcards are literal');
        self::assertCount(1, $this->search($this->unique, limit: 1));
    }

    #[Test]
    public function a_name_with_like_wildcards_and_the_escape_character_is_found_literally(): void
    {
        $company = PartyId::random();
        $this->organizations()->registerCompany(new RegisterCompany($company, [OrganizationName::of($this->unique . ' 50%_off! Outlet', OrganizationNameUse::general)], $this->now));

        self::assertEquals([$company], $this->ids($this->search($this->unique . ' 50%_off!')));
        self::assertSame([], $this->search($this->unique . ' 50x_off!'), '% does not match any character');
        self::assertSame([], $this->search($this->unique . ' 50%xoff!'), '_ does not match any character');
    }

    #[Test]
    public function a_renamed_or_expired_organization_name_is_searched_as_it_is_now(): void
    {
        $company = PartyId::random();
        $this->organizations()->registerCompany(new RegisterCompany($company, [OrganizationName::of('Stara ' . $this->unique, OrganizationNameUse::general)], $this->now));
        $this->organizations()->setOrganizationName(new DefineOrganizationName($company, OrganizationName::of('Nowa ' . $this->unique, OrganizationNameUse::general), $this->now));
        $this->organizations()->setOrganizationName(new DefineOrganizationName($company, OrganizationName::of('Prawna ' . $this->unique, OrganizationNameUse::legalForm), $this->now));
        $this->organizations()->invalidateOrganizationName(new InvalidateOrganizationName($company, OrganizationNameUse::legalForm, $this->now->modify('-1 hour'), $this->now));

        self::assertSame([], $this->search('Stara ' . $this->unique));
        self::assertEquals([new PartySummary($company, PartyKind::ORGANIZATION, 'Nowa ' . $this->unique, [])], $this->search('Nowa ' . $this->unique));
        self::assertSame([], $this->search('Prawna ' . $this->unique), 'expired an hour ago');
        self::assertEquals([$company], $this->ids($this->search('Prawna ' . $this->unique, validAt: $this->now->modify('-2 hours'))));
    }

    #[Test]
    public function parties_are_found_by_a_registered_identifier_until_it_is_removed(): void
    {
        $company = PartyId::random();
        $vat = new TaxNumber('PL' . random_int(1000000000, 9999999999));
        $this->organizations()->registerCompany(new RegisterCompany($company, [OrganizationName::of('Firma ' . $this->unique, OrganizationNameUse::general)], $this->now));
        $this->organizations()->addRegisteredIdentifier(new AddRegisteredIdentifier($company, $vat, $this->now));

        self::assertEquals([$company], $this->ids($this->queries()->findByRegisteredIdentifier(new FindPartiesByRegisteredIdentifier((string) $vat))));
        self::assertEquals([$company], $this->ids($this->queries()->findByRegisteredIdentifier(new FindPartiesByRegisteredIdentifier(' ' . $vat . ' ', RegisteredIdentifierType::VAT))));
        self::assertSame([], $this->queries()->findByRegisteredIdentifier(new FindPartiesByRegisteredIdentifier((string) $vat, RegisteredIdentifierType::PESEL)), 'other type');

        $this->organizations()->removeRegisteredIdentifier(new RemoveRegisteredIdentifier($company, $vat, $this->now));

        self::assertSame([], $this->queries()->findByRegisteredIdentifier(new FindPartiesByRegisteredIdentifier((string) $vat)));
    }

    #[Test]
    public function current_addresses_are_found_by_type_and_use(): void
    {
        $party = PartyId::random();
        $email = new EmailAddress(AddressId::random(), $party, EmailAddressDetails::of('biuro@example.com'), [AddressUseType::CONTACT, AddressUseType::BILLING]);
        $gln = new GLNAddress(AddressId::random(), $party, GLNAddressDetails::of(new GlobalLocationNumber('5901234123457')), [AddressUseType::SHIPPING], Validity::from($this->now->modify('+1 month')));
        $this->addresses()->defineAddress(new DefineAddress($party, $email, $this->now));
        $this->addresses()->defineAddress(new DefineAddress($party, $gln, $this->now));

        $emails = $this->queries()->addressesByType(new FindAddressesByType($party, AddressType::EMAIL));
        self::assertCount(1, $emails);
        self::assertEquals($email->id(), $emails[0]->addressId);
        self::assertSame(['email' => 'biuro@example.com'], $emails[0]->details);
        self::assertSame([AddressUseType::CONTACT, AddressUseType::BILLING], $emails[0]->useTypes);
        self::assertSame([], $this->queries()->addressesByUseType(new FindAddressesByUseType($party, AddressUseType::SHIPPING)), 'the GLN is valid from next month');
        self::assertCount(1, $this->queries()->addressesByUseType(new FindAddressesByUseType($party, AddressUseType::SHIPPING, new \DateTimeImmutable('+2 months'))));

        $all = $this->queries()->addresses(new FindAddresses($party));
        self::assertEquals([$email->id(), $gln->id()], array_map(static fn(AddressRecord $address): AddressId => $address->addressId, $all), 'every address, also one valid only from next month');
        self::assertSame(Validity::from($this->now->modify('+1 month'))->validFrom->getTimestamp(), $all[1]->validFrom?->getTimestamp());
        self::assertEquals([$email->id()], array_map(static fn(AddressRecord $address): AddressId => $address->addressId, $this->queries()->addresses(new FindAddresses($party, validAt: $this->now))));
        self::assertEquals([$gln->id()], array_map(static fn(AddressRecord $address): AddressId => $address->addressId, $this->queries()->addresses(new FindAddresses($party, AddressType::GLN))));
        self::assertEquals([$email->id()], array_map(static fn(AddressRecord $address): AddressId => $address->addressId, $this->queries()->addresses(new FindAddresses($party, addressUseType: AddressUseType::BILLING))));
        self::assertSame([], $this->queries()->addresses(new FindAddresses($party, AddressType::GLN, AddressUseType::BILLING)));

        $this->addresses()->removeAddress(new RemoveAddress($party, $email->id(), $this->now));

        self::assertSame([], $this->queries()->addressesByUseType(new FindAddressesByUseType($party, AddressUseType::BILLING)));
    }

    #[Test]
    public function relationships_are_found_for_a_party_and_between_two_parties_while_valid(): void
    {
        $subsidiary = $this->company(Subsidiary::asRole());
        $headOffice = $this->company(HeadOffice::asRole());
        $client = $this->company(Client::asRole());
        $owns = PartyRelationshipId::random();
        $serves = PartyRelationshipId::random();
        $this->relationshipsGateway()->addPartyRelationship(new AddPartyRelationship($owns, PartyRole::of($subsidiary, Subsidiary::asRole()), PartyRole::of($headOffice, HeadOffice::asRole()), RelationshipName::of('subsidiary of'), Validity::from($this->now->modify('-1 year')), $this->now));
        $this->relationshipsGateway()->addPartyRelationship(new AddPartyRelationship($serves, PartyRole::of($client, Client::asRole()), PartyRole::of($subsidiary, Subsidiary::asRole()), RelationshipName::of('customer of'), Validity::from($this->now->modify('-1 year')), $this->now));

        $ofSubsidiary = $this->queries()->relationshipsOf(new FindPartyRelationships($subsidiary));
        self::assertEqualsCanonicalizing([(string) $owns, (string) $serves], array_map(static fn($record): string => (string) $record->relationshipId, $ofSubsidiary), 'at either end');
        $between = $this->queries()->relationshipsBetween(new FindPartiesRelationships($subsidiary, $headOffice));
        self::assertCount(1, $between);
        self::assertSame('subsidiary of', $between[0]->name);
        self::assertSame((string) Subsidiary::asRole(), $between[0]->fromRole);
        self::assertSame([], $this->queries()->relationshipsBetween(new FindPartiesRelationships($headOffice, $subsidiary)), 'directed');

        $this->relationshipsGateway()->invalidatePartyRelationship(new InvalidatePartyRelationship($owns, $this->now->modify('-1 day'), $this->now));

        self::assertSame([], $this->queries()->relationshipsBetween(new FindPartiesRelationships($subsidiary, $headOffice)), 'ended yesterday');
        self::assertCount(1, $this->queries()->relationshipsBetween(new FindPartiesRelationships($subsidiary, $headOffice, $this->now->modify('-1 month'))), 'valid a month ago');
    }

    #[Test]
    public function a_relationship_reads_back_by_its_id_and_a_party_s_relationships_whatever_their_validity(): void
    {
        $subsidiary = $this->company(Subsidiary::asRole());
        $headOffice = $this->company(HeadOffice::asRole(), Client::asRole());
        $owns = PartyRelationshipId::random();
        $serves = PartyRelationshipId::random();
        $this->relationshipsGateway()->addPartyRelationship(new AddPartyRelationship($owns, PartyRole::of($subsidiary, Subsidiary::asRole()), PartyRole::of($headOffice, HeadOffice::asRole()), RelationshipName::of('subsidiary of'), Validity::between($this->now->modify('-1 year'), $this->now->modify('+1 year')), $this->now));
        $this->relationshipsGateway()->addPartyRelationship(new AddPartyRelationship($serves, PartyRole::of($headOffice, Client::asRole()), PartyRole::of($subsidiary, Subsidiary::asRole()), RelationshipName::of('customer of'), Validity::from($this->now->modify('+1 month')), $this->now));
        $this->relationshipsGateway()->invalidatePartyRelationship(new InvalidatePartyRelationship($owns, $this->now->modify('-1 day'), $this->now));

        self::assertEquals(
            new PartyRelationshipRecord($owns, 'subsidiary of', $subsidiary, (string) Subsidiary::asRole(), $headOffice, (string) HeadOffice::asRole(), $this->now->modify('-1 year'), $this->now->modify('-1 day'), $this->now),
            $this->queries()->relationship($owns),
        );
        self::assertNull($this->queries()->relationship(PartyRelationshipId::random()));

        $found = fn(FindRelationships $query): array => array_map(static fn(PartyRelationshipRecord $record): string => (string) $record->relationshipId, $this->queries()->relationships($query));
        self::assertEqualsCanonicalizing([(string) $owns, (string) $serves], $found(new FindRelationships($headOffice)), 'ended or not started yet');
        self::assertSame([(string) $owns], $found(new FindRelationships($headOffice, HeadOffice::asRole())), 'in a role, at the "to" end');
        self::assertSame([(string) $serves], $found(new FindRelationships($headOffice, Client::asRole())), 'in a role, at the "from" end');
        self::assertSame([(string) $owns], $found(new FindRelationships($subsidiary, Subsidiary::asRole(), $this->now->modify('-1 month'))), 'valid at a moment');
        self::assertSame([(string) $serves], $found(new FindRelationships($subsidiary, validAt: $this->now->modify('+2 months'))));
        self::assertSame([], $found(new FindRelationships($subsidiary, Client::asRole())), 'a role the party does not have in them');
    }

    #[Test]
    public function a_relationship_is_refused_unless_both_parties_are_registered_in_their_roles(): void
    {
        $subsidiary = $this->company(Subsidiary::asRole());
        $headOffice = $this->company(HeadOffice::asRole());
        $add = fn(PartyRole $from, PartyRole $to) => $this->relationshipsGateway()->addPartyRelationship(new AddPartyRelationship(PartyRelationshipId::random(), $from, $to, RelationshipName::of('subsidiary of'), Validity::always(), $this->now));

        foreach ([
            'an unregistered party' => [PartyRole::of(PartyId::random(), Subsidiary::asRole()), PartyRole::of($headOffice, HeadOffice::asRole())],
            'a role the "from" party does not hold' => [PartyRole::of($subsidiary, Client::asRole()), PartyRole::of($headOffice, HeadOffice::asRole())],
            'a role the "to" party does not hold' => [PartyRole::of($subsidiary, Subsidiary::asRole()), PartyRole::of($headOffice, Client::asRole())],
        ] as $case => [$from, $to]) {
            try {
                $add($from, $to);
                self::fail($case . ' is refused');
            } catch (\DomainException $refused) {
                self::assertStringContainsString('is not allowed between', $refused->getMessage(), $case);
            }
        }

        $add(PartyRole::of($subsidiary, Subsidiary::asRole()), PartyRole::of($headOffice, HeadOffice::asRole()));
        self::assertCount(1, $this->queries()->relationships(new FindRelationships($headOffice)));
    }

    private function company(Role ...$roles): PartyId
    {
        $company = PartyId::random();
        $this->organizations()->registerCompany(new RegisterCompany($company, [OrganizationName::of('Spółka ' . $this->unique, OrganizationNameUse::general)], $this->now, array_values($roles)));

        return $company;
    }

    /** @return list<PartySummary> */
    private function search(string $text, ?PartyKind $kind = null, ?\DateTimeImmutable $validAt = null, int $limit = 50): array
    {
        return $this->queries()->searchByName(new SearchPartiesByName($text, $kind, $validAt, $limit));
    }

    /**
     * @param list<PartySummary> $summaries
     *
     * @return list<PartyId>
     */
    private function ids(array $summaries): array
    {
        return array_map(static fn(PartySummary $summary): PartyId => $summary->partyId, $summaries);
    }

    private function queries(): PartyQueriesGateway
    {
        return $this->ecotone->getGateway(PartyQueriesGateway::class);
    }

    private function persons(): PersonGateway
    {
        return $this->ecotone->getGateway(PersonGateway::class);
    }

    private function organizations(): OrganizationGateway
    {
        return $this->ecotone->getGateway(OrganizationGateway::class);
    }

    private function addresses(): AddressesGateway
    {
        return $this->ecotone->getGateway(AddressesGateway::class);
    }

    private function relationshipsGateway(): PartyRelationshipGateway
    {
        return $this->ecotone->getGateway(PartyRelationshipGateway::class);
    }
}
