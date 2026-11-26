<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\GlobalLocationNumber;
use ByDomain\ArchIM\Party\Address\AddressUseType;
use ByDomain\ArchIM\Party\Address\EmailAddressDetails;
use ByDomain\ArchIM\Party\Address\GeoAddressDetails;
use ByDomain\ArchIM\Party\Address\GLNAddressDetails;
use ByDomain\ArchIM\Party\Capability\Capability;
use ByDomain\ArchIM\Party\Capability\OperatingScope\LocationScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\QuantityScope;
use ByDomain\ArchIM\Party\Event;
use ByDomain\ArchIM\Party\Fixture\InMemoryPersonalDataKeys;
use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\Organization\OrganizationNameUse;
use ByDomain\ArchIM\Party\PartyRelationship\RelationshipName;
use ByDomain\ArchIM\Party\Person\PersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\CapabilityId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyRelationshipId;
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
use Ecotone\Modelling\Attribute\NamedEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PartyEventConvertersTest extends TestCase
{
    private InMemoryPersonalDataKeys $keys;

    protected function setUp(): void
    {
        $this->keys = new InMemoryPersonalDataKeys();
    }

    #[Test]
    #[DataProvider('events')]
    public function a_private_event_survives_the_event_store_shape(object $event): void
    {
        self::assertEquals($event, $this->converter('to', $event::class)($this->stored($event)));
    }

    #[Test]
    public function every_private_event_has_converters_and_a_case_here(): void
    {
        $covered = array_map(static fn(array $case): string => $case[0]::class, iterator_to_array(self::events()));
        $private = [];
        foreach (glob(\dirname(__DIR__, 3) . '/src/Event/*.php') ?: [] as $file) {
            $class = 'ByDomain\\ArchIM\\Party\\Event\\' . basename($file, '.php');
            if (new \ReflectionClass($class)->getAttributes(NamedEvent::class) !== []) {
                $private[] = $class;
            }
        }

        self::assertEqualsCanonicalizing($private, array_values(array_unique($covered)));
    }

    #[Test]
    public function open_ends_of_a_validity_are_stored_as_null_and_dates_keep_microseconds(): void
    {
        $at = new \DateTimeImmutable('2026-11-25T10:15:30.123456+01:00');

        self::assertSame(['validFrom' => null, 'validTo' => null], StoredValues::validity(Validity::always()));
        self::assertSame(['validFrom' => '2026-11-25T10:15:30.123456+01:00', 'validTo' => null], StoredValues::validity(Validity::from($at)));
        self::assertEquals(Validity::until($at), StoredValues::toValidity(['validFrom' => null, 'validTo' => StoredValues::date($at)]));
        self::assertEquals($at, StoredValues::toDate(StoredValues::date($at)));
    }

    #[Test]
    public function personal_data_is_sealed_and_what_is_not_personal_stays_plain(): void
    {
        $person = PartyId::random();
        $organization = PartyId::random();
        $at = new \DateTimeImmutable('2026-11-26T09:00:00+00:00');

        $personRegistered = json_encode($this->stored(new Event\PersonRegistered($person, new PersonalData('Jan', 'Kowalski'), [Client::asRole()], [new Pesel('44051401359')], $at)), \JSON_THROW_ON_ERROR);
        $address = json_encode($this->stored(new Event\EmailAddressDefined(AddressId::random(), $person, EmailAddressDetails::of('jan@example.com'), [], Validity::always(), $at)), \JSON_THROW_ON_ERROR);
        $organizationRegistered = json_encode($this->stored(new Event\OrganizationRegistered($organization, [OrganizationName::of('ACME', OrganizationNameUse::general)], [], [new TaxNumber('PL5260250274')], $at)), \JSON_THROW_ON_ERROR);

        foreach (['Kowalski', '44051401359'] as $personal) {
            self::assertStringNotContainsString($personal, $personRegistered);
        }
        self::assertStringContainsString('PESEL', $personRegistered, 'the type of an identifier stays readable');
        self::assertStringNotContainsString('jan@example.com', $address);
        self::assertStringContainsString('ACME', $organizationRegistered, 'organization names are not personal');
        self::assertStringNotContainsString('PL5260250274', $organizationRegistered, 'identifiers are sealed for every party');
    }

    #[Test]
    public function data_given_after_an_erasure_is_sealed_with_a_new_key(): void
    {
        $person = PartyId::random();
        $at = new \DateTimeImmutable('2026-11-26T09:00:00+00:00');
        $before = json_encode($this->stored(new Event\RegisteredIdentifierAdded($person, new Pesel('44051401359'), $at)), \JSON_THROW_ON_ERROR);
        $this->keys->forget($person);

        $after = $this->stored(new Event\RegisteredIdentifierAdded($person, new Pesel('02070803628'), $at));
        $address = $this->stored(new Event\EmailAddressDefined(AddressId::random(), $person, EmailAddressDetails::of('jan@example.com'), [], Validity::always(), $at));

        self::assertStringNotContainsString('02070803628', json_encode($after, \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('jan@example.com', json_encode($address, \JSON_THROW_ON_ERROR));
        self::assertEquals(new Pesel('02070803628'), $this->converter('to', Event\RegisteredIdentifierAdded::class)($after)->registeredIdentifier, 'the new data is readable');
        self::assertSame('erased', (string) $this->converter('to', Event\RegisteredIdentifierAdded::class)(json_decode($before, true, flags: \JSON_THROW_ON_ERROR))->registeredIdentifier, 'the earlier data stays erased');
    }

    #[Test]
    public function once_the_key_is_forgotten_the_personal_data_reads_as_erased(): void
    {
        $person = PartyId::random();
        $at = new \DateTimeImmutable('2026-11-26T09:00:00+00:00');
        $passport = new PassportNumber('AB1234567', Validity::between($at, $at->modify('+10 years')));
        $registered = new Event\PersonRegistered($person, new PersonalData('Jan', 'Kowalski'), [Client::asRole()], [new Pesel('44051401359'), $passport], $at);
        $geo = new Event\GeoAddressDefined(AddressId::random(), $person, new GeoAddressDetails('Dom', 'Długa', '1', '2', 'Kraków', ZipCode::of('31-147'), 'PL'), [AddressUseType::RESIDENTIAL], Validity::always(), $at);
        $email = new Event\EmailAddressUpdated(AddressId::random(), $person, EmailAddressDetails::of('jan@example.com'), [], Validity::always(), $at);
        $gln = new Event\GLNAddressDefined(AddressId::random(), $person, GLNAddressDetails::of(new GlobalLocationNumber('5901234123457')), [], Validity::always(), $at);
        $stored = array_map($this->stored(...), [$registered, $geo, $email, $gln]);

        $this->keys->forget($person);

        $erased = $this->converter('to', Event\PersonRegistered::class)($stored[0]);
        self::assertEquals(PersonalData::empty(), $erased->personalData);
        self::assertEquals([new Pesel('erased'), new PassportNumber('erased', Validity::always())], $erased->registeredIdentifiers);
        self::assertEquals([Client::asRole()], $erased->roles, 'what is not personal stays');
        self::assertSame('', $this->converter('to', Event\GeoAddressDefined::class)($stored[1])->details->street);
        self::assertSame('erased@erased.invalid', $this->converter('to', Event\EmailAddressUpdated::class)($stored[2])->details->email);
        self::assertSame('0000000000000', (string) $this->converter('to', Event\GLNAddressDefined::class)($stored[3])->details->gln);
    }

    public static function events(): \Generator
    {
        $party = PartyId::random();
        $other = PartyId::random();
        $at = new \DateTimeImmutable('2026-11-25T10:15:30.123456+00:00');
        $later = new \DateTimeImmutable('2027-01-31T23:59:59.000001+00:00');
        $between = Validity::between($at, $later);
        $identifiers = [new Pesel('44051401359'), new TaxNumber('PL5260250274'), new PassportNumber('AB1234567', $between), new TextualRegisteredIdentifier('crm-42', Validity::from($at))];
        $name = OrganizationName::of('ACME', OrganizationNameUse::general, Validity::from($at));
        $relationship = PartyRelationshipId::random();
        $from = PartyRole::of($party, Subsidiary::asRole());
        $to = PartyRole::of($other, HeadOffice::asRole());
        $address = AddressId::random();
        $email = EmailAddressDetails::of('jan@example.com');
        $geo = new GeoAddressDetails('Office', 'Długa', '1', '2', 'Kraków', ZipCode::of('31-147'), 'PL');
        $gln = GLNAddressDetails::of(new GlobalLocationNumber('5901234123457'));
        $useTypes = [AddressUseType::BILLING, AddressUseType::SHIPPING];
        $capability = Capability::forParty($party)->type('SERVICE')->withScope(LocationScope::of('PL-MA'))->withScope(QuantityScope::maxPerDay(5))->validBetween($at, $later)->build();

        yield 'PersonRegistered' => [new Event\PersonRegistered($party, new PersonalData('Jan', 'Kowalski'), [Client::asRole()], $identifiers, $at)];
        yield 'OrganizationRegistered' => [new Event\OrganizationRegistered($party, [$name, OrganizationName::of('ACME sp. z o.o.', OrganizationNameUse::legalForm)], [Client::asRole(), HeadOffice::asRole()], $identifiers, $at)];
        yield 'PersonalDataErased' => [new Event\PersonalDataErased($party, $at)];
        yield 'PersonalDataUpdated' => [new Event\PersonalDataUpdated($party, new PersonalData('Jan', 'Nowak'), $at)];
        yield 'OrganizationNameDefined' => [new Event\OrganizationNameDefined($party, $name, $at)];
        yield 'OrganizationNameUpdated' => [new Event\OrganizationNameUpdated($party, $name, $at)];
        yield 'OrganizationNameInvalidated' => [new Event\OrganizationNameInvalidated($party, $name->expire($later), $at)];
        yield 'RoleAdded' => [new Event\RoleAdded($party, Client::asRole(), $at)];
        yield 'RoleRemoved' => [new Event\RoleRemoved($party, Client::asRole(), $at)];
        yield 'RegisteredIdentifierAdded' => [new Event\RegisteredIdentifierAdded($party, $identifiers[2], $at)];
        yield 'RegisteredIdentifierRemoved' => [new Event\RegisteredIdentifierRemoved($party, $identifiers[0], $at)];
        yield 'PartyRelationshipAdded' => [new Event\PartyRelationshipAdded($relationship, RelationshipName::of('subsidiary of'), $from, $to, Validity::from($at), $at)];
        yield 'PartyRelationshipInvalidated' => [new Event\PartyRelationshipInvalidated($relationship, RelationshipName::of('subsidiary of'), $from, $to, $later, $at)];
        yield 'EmailAddressDefined' => [new Event\EmailAddressDefined($address, $party, $email, $useTypes, Validity::always(), $at)];
        yield 'EmailAddressUpdated' => [new Event\EmailAddressUpdated($address, $party, $email, [], $between, $at)];
        yield 'EmailAddressRemoved' => [new Event\EmailAddressRemoved($address, $party, $at)];
        yield 'GeoAddressDefined' => [new Event\GeoAddressDefined($address, $party, $geo, $useTypes, Validity::always(), $at)];
        yield 'GeoAddressUpdated' => [new Event\GeoAddressUpdated($address, $party, $geo, $useTypes, $between, $at)];
        yield 'GeoAddressRemoved' => [new Event\GeoAddressRemoved($address, $party, $at)];
        yield 'GLNAddressDefined' => [new Event\GLNAddressDefined($address, $party, $gln, $useTypes, Validity::always(), $at)];
        yield 'GLNAddressUpdated' => [new Event\GLNAddressUpdated($address, $party, $gln, $useTypes, $between, $at)];
        yield 'GLNAddressRemoved' => [new Event\GLNAddressRemoved($address, $party, $at)];
        yield 'CapabilityAdded' => [new Event\CapabilityAdded($party, $capability, $at)];
        yield 'CapabilityInvalidated' => [new Event\CapabilityInvalidated($party, CapabilityId::random(), $later, $at)];
    }

    /** @return array<string, mixed> as stored: through JSON */
    private function stored(object $event): array
    {
        return json_decode(json_encode($this->converter('from', $event::class)($event), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function converter(string $direction, string $eventClass): \Closure
    {
        foreach ([new PartyEventConverters($this->keys), new PartyRelationshipEventConverters(), new AddressEventConverters($this->keys), new CapabilityEventConverters()] as $converters) {
            foreach (new \ReflectionObject($converters)->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                $type = $direction === 'from' ? $method->getParameters()[0]->getType() : $method->getReturnType();
                if ($type instanceof \ReflectionNamedType && $type->getName() === $eventClass) {
                    return $method->getClosure($converters);
                }
            }
        }

        self::fail(\sprintf('No converter %s %s', $direction, $eventClass));
    }
}
