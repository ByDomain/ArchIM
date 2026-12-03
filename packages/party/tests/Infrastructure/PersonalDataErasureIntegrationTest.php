<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure;

use ArchIM\Party\Address\AddressUseType;
use ArchIM\Party\Address\EmailAddress;
use ArchIM\Party\Address\EmailAddressDetails;
use ArchIM\Party\Addresses;
use ArchIM\Party\Infrastructure\PersonalData\PartyPersonalDataKeys;
use ArchIM\Party\Organization;
use ArchIM\Party\Organization\OrganizationName;
use ArchIM\Party\Organization\OrganizationNameUse;
use ArchIM\Party\Party;
use ArchIM\Party\Person;
use ArchIM\Party\Person\PersonalData;
use ArchIM\Party\PublishedLanguage\AddressesGateway;
use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\Command\AddRegisteredIdentifier;
use ArchIM\Party\PublishedLanguage\Command\DefineAddress;
use ArchIM\Party\PublishedLanguage\Command\ErasePersonalData;
use ArchIM\Party\PublishedLanguage\Command\RegisterCompany;
use ArchIM\Party\PublishedLanguage\Command\RegisterPerson;
use ArchIM\Party\PublishedLanguage\Command\UpdatePersonalData;
use ArchIM\Party\PublishedLanguage\OrganizationGateway;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\PublishedLanguage\PersonGateway;
use ArchIM\Party\ReadModel\FindPartiesByRegisteredIdentifier;
use ArchIM\Party\ReadModel\PartyQueriesGateway;
use ArchIM\Party\ReadModel\SearchPartiesByName;
use ArchIM\Party\RegisteredIdentifier\Pesel;
use ArchIM\Party\RegisteredIdentifier\TaxNumber;
use ArchIM\Party\Roles\Client;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Crypto-shredding on real PostgreSQL: a person's personal data never reaches the event store in plain text, and once
 * erased it cannot be read from any stored event, read model or query; the person stays a usable party.
 */
#[Group('integration')]
final class PersonalDataErasureIntegrationTest extends TestCase
{
    private const string REGISTERED_AT = '2026-11-02T09:00:00+00:00';
    private const string ERASED_AT = '2026-11-20T15:30:00+00:00';
    private const string GIVEN_AGAIN_AT = '2026-11-25T08:00:00+00:00';

    protected function setUp(): void
    {
        PartyDatabase::requireDatabase($this);
    }

    #[Test]
    public function an_erased_person_cannot_be_read_from_any_stored_event_read_model_or_query(): void
    {
        $ecotone = PartyDatabase::bootstrap();
        $unique = bin2hex(random_bytes(6));
        $person = PartyId::random();
        $pesel = '9' . random_int(1000000000, 9999999999);
        $email = 'ewa.' . $unique . '@example.com';
        $persons = $ecotone->getGateway(PersonGateway::class);
        $persons->register(new RegisterPerson($person, new PersonalData('Ewa', 'Zapomniana' . $unique), new \DateTimeImmutable(self::REGISTERED_AT), [Client::asRole()], [new Pesel($pesel)]));
        $ecotone->getGateway(AddressesGateway::class)->defineAddress(new DefineAddress($person, new EmailAddress(AddressId::random(), $person, EmailAddressDetails::of($email), [AddressUseType::CONTACT]), new \DateTimeImmutable(self::REGISTERED_AT)));

        self::assertSame([], $this->storedEventsContaining([$unique, $pesel]), 'sealed from the start');
        self::assertCount(1, $this->queries($ecotone)->searchByName(new SearchPartiesByName('Zapomniana' . $unique)));

        $persons->erasePersonalData(new ErasePersonalData($person, new \DateTimeImmutable(self::ERASED_AT)));

        self::assertFalse(PartyDatabase::connection()->fetchOne('SELECT 1 FROM ' . PartyPersonalDataKeys::TABLE . ' WHERE party_id = ?', [(string) $person]), 'the key is forgotten');
        self::assertSame([], $this->queries($ecotone)->searchByName(new SearchPartiesByName('Zapomniana' . $unique)));
        self::assertSame([], $this->queries($ecotone)->findByRegisteredIdentifier(new FindPartiesByRegisteredIdentifier($pesel)));
        $party = $this->queries($ecotone)->party($person);
        self::assertNotNull($party);
        self::assertNull($party->lastName);
        self::assertSame([], $party->names);
        self::assertSame(['client'], $party->roles, 'the party itself stays');
        self::assertSame([], $ecotone->getAggregate(Addresses::class, $person)->asArray(), 'its addresses were removed');
        self::assertFalse(PartyDatabase::connection()->fetchOne('SELECT 1 FROM party_addresses WHERE party_id = ?', [(string) $person]));

        $reloaded = PartyDatabase::bootstrap()->getAggregate(Person::class, $person);
        self::assertEquals(PersonalData::empty(), $reloaded->personalData(), 'replayed from the store, the earlier events read as erased');
        self::assertSame([], $reloaded->registeredIdentifiers());
    }

    #[Test]
    public function an_erased_person_can_be_given_new_personal_data_sealed_with_a_new_key(): void
    {
        $ecotone = PartyDatabase::bootstrap();
        $person = PartyId::random();
        $persons = $ecotone->getGateway(PersonGateway::class);
        $persons->register(new RegisterPerson($person, new PersonalData('Old', 'Name'), new \DateTimeImmutable(self::REGISTERED_AT)));
        $persons->erasePersonalData(new ErasePersonalData($person, new \DateTimeImmutable(self::ERASED_AT)));

        $persons->updatePersonalData(new UpdatePersonalData($person, new PersonalData('New', 'Name'), new \DateTimeImmutable(self::GIVEN_AGAIN_AT)));

        self::assertEquals(new PersonalData('New', 'Name'), PartyDatabase::bootstrap()->getAggregate(Person::class, $person)->personalData());
        self::assertSame(3, PartyDatabase::eventsOf(Party::STREAM, (string) $person));
    }

    #[Test]
    public function identifiers_and_addresses_given_after_an_erasure_never_reach_the_event_store_in_plain_text(): void
    {
        $ecotone = PartyDatabase::bootstrap();
        $unique = bin2hex(random_bytes(6));
        $person = PartyId::random();
        $pesel = '8' . random_int(1000000000, 9999999999);
        $email = 'nowy.' . $unique . '@example.com';
        $persons = $ecotone->getGateway(PersonGateway::class);
        $persons->register(new RegisterPerson($person, new PersonalData('Jan', 'Nowak'), new \DateTimeImmutable(self::REGISTERED_AT)));
        $persons->erasePersonalData(new ErasePersonalData($person, new \DateTimeImmutable(self::ERASED_AT)));

        $persons->addRegisteredIdentifier(new AddRegisteredIdentifier($person, new Pesel($pesel), new \DateTimeImmutable(self::GIVEN_AGAIN_AT)));
        $ecotone->getGateway(AddressesGateway::class)->defineAddress(new DefineAddress($person, new EmailAddress(AddressId::random(), $person, EmailAddressDetails::of($email), [AddressUseType::CONTACT]), new \DateTimeImmutable(self::GIVEN_AGAIN_AT)));

        self::assertSame([], $this->storedEventsContaining([$unique, $pesel]), 'sealed with a new key');
        self::assertNotFalse(PartyDatabase::connection()->fetchOne('SELECT 1 FROM ' . PartyPersonalDataKeys::TABLE . ' WHERE party_id = ?', [(string) $person]));
        self::assertEquals([new Pesel($pesel)], PartyDatabase::bootstrap()->getAggregate(Person::class, $person)->registeredIdentifiers(), 'readable with the new key');
    }

    #[Test]
    public function the_personal_data_of_an_organization_cannot_be_erased(): void
    {
        $ecotone = PartyDatabase::bootstrap();
        $organization = PartyId::random();
        $taxNumber = new TaxNumber('PL5260250274');
        $ecotone->getGateway(OrganizationGateway::class)->registerCompany(new RegisterCompany($organization, [OrganizationName::of('ACME ' . bin2hex(random_bytes(4)), OrganizationNameUse::general)], new \DateTimeImmutable(self::REGISTERED_AT), [], [$taxNumber]));

        try {
            $ecotone->getGateway(PersonGateway::class)->erasePersonalData(new ErasePersonalData($organization, new \DateTimeImmutable(self::ERASED_AT)));
            self::fail('An organization is not a person');
        } catch (\DomainException $exception) {
            self::assertSame(\sprintf('Party %s is not a person.', $organization), $exception->getMessage());
        }

        self::assertNotFalse(PartyDatabase::connection()->fetchOne('SELECT 1 FROM ' . PartyPersonalDataKeys::TABLE . ' WHERE party_id = ?', [(string) $organization]), 'its key is kept');
        self::assertEquals([$taxNumber], PartyDatabase::bootstrap()->getAggregate(Organization::class, $organization)->registeredIdentifiers());
    }

    #[Test]
    public function an_address_defined_before_the_registration_is_sealed_too(): void
    {
        $ecotone = PartyDatabase::bootstrap();
        $unique = bin2hex(random_bytes(6));
        $person = PartyId::random();
        $ecotone->getGateway(AddressesGateway::class)->defineAddress(new DefineAddress($person, new EmailAddress(AddressId::random(), $person, EmailAddressDetails::of('pierwszy.' . $unique . '@example.com'), [AddressUseType::CONTACT]), new \DateTimeImmutable(self::REGISTERED_AT)));

        self::assertSame([], $this->storedEventsContaining([$unique]));
    }

    /**
     * Stored events of the Party streams whose payload contains any of the texts.
     *
     * @param list<string> $texts
     *
     * @return list<string>
     */
    private function storedEventsContaining(array $texts): array
    {
        $connection = PartyDatabase::connection();
        $found = [];
        foreach ([Party::STREAM, Addresses::STREAM] as $stream) {
            $table = $connection->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [$stream]);
            if ($table === false) {
                continue; // a stream not created yet (a fresh database) holds no events
            }
            foreach ($texts as $text) {
                $found = [...$found, ...$connection->fetchFirstColumn(\sprintf('SELECT event_name FROM %s WHERE payload::text LIKE ?', $table), ['%' . $text . '%'])];
            }
        }

        return $found;
    }

    private function queries(\Ecotone\Lite\Test\FlowTestSupport $ecotone): PartyQueriesGateway
    {
        return $ecotone->getGateway(PartyQueriesGateway::class);
    }
}
