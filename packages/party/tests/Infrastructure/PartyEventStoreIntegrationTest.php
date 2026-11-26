<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure;

use ByDomain\ArchIM\Messaging\Contract\JsonSchemaContract;
use ByDomain\ArchIM\Messaging\MessageHeaders;
use ByDomain\ArchIM\Messaging\Outbox\OutboxConfig;
use ByDomain\ArchIM\Party\Address\AddressUseType;
use ByDomain\ArchIM\Party\Address\EmailAddress;
use ByDomain\ArchIM\Party\Address\EmailAddressDetails;
use ByDomain\ArchIM\Party\Addresses;
use ByDomain\ArchIM\Party\Capability\Capability;
use ByDomain\ArchIM\Party\Capability\OperatingScope\LocationScope;
use ByDomain\ArchIM\Party\Fixture\EveryPublicEvent;
use ByDomain\ArchIM\Party\Fixture\RecordingDistributedBus;
use ByDomain\ArchIM\Party\Organization;
use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\Organization\OrganizationNameUse;
use ByDomain\ArchIM\Party\Party;
use ByDomain\ArchIM\Party\PartyRelationship;
use ByDomain\ArchIM\Party\PartyRelationship\RelationshipName;
use ByDomain\ArchIM\Party\Person;
use ByDomain\ArchIM\Party\Person\PersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressesGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\CapabilitiesGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddCapability;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddPartyRelationship;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRole;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\DefineAddress;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\InvalidatePartyRelationship;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RegisterCompany;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RegisterPerson;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\UpdatePersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\ContractTest;
use ByDomain\ArchIM\Party\PublishedLanguage\OrganizationGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyRelationshipGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use ByDomain\ArchIM\Party\PublishedLanguage\PersonGateway;
use ByDomain\ArchIM\Party\RegisteredIdentifier\PassportNumber;
use ByDomain\ArchIM\Party\RegisteredIdentifier\TaxNumber;
use ByDomain\ArchIM\Party\Roles\Client;
use ByDomain\ArchIM\Party\Roles\HeadOffice;
use ByDomain\ArchIM\Party\Roles\PartyRole;
use ByDomain\ArchIM\Validity;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Party's aggregates in the PDO event store on real PostgreSQL: every stream is written with the hand-written converters
 * and read back whole; the events, the read models and the public events commit together.
 */
#[Group('integration')]
final class PartyEventStoreIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        PartyDatabase::requireDatabase($this);
    }

    #[Test]
    public function every_aggregate_is_stored_as_its_events_and_read_back_whole(): void
    {
        $ecotone = PartyDatabase::bootstrap();
        $at = new \DateTimeImmutable('2026-11-25T10:15:30.123456+00:00');
        $person = PartyId::random();
        $company = PartyId::random();
        $passport = new PassportNumber('AB' . random_int(1000000, 9999999), Validity::between($at, $at->modify('+10 years')));

        $persons = $ecotone->getGateway(PersonGateway::class);
        $persons->register(new RegisterPerson($person, new PersonalData('Jan', 'Kowalski'), $at, [Client::asRole()], [$passport]));
        $persons->updatePersonalData(new UpdatePersonalData($person, new PersonalData('Jan', 'Nowak'), $at));
        $ecotone->getGateway(OrganizationGateway::class)->registerCompany(new RegisterCompany($company, [OrganizationName::of('ACME', OrganizationNameUse::general, Validity::from($at))], $at));
        $ecotone->getGateway(OrganizationGateway::class)->addRole(new AddRole($company, HeadOffice::asRole(), $at));
        $ecotone->getGateway(OrganizationGateway::class)->addRegisteredIdentifier(new AddRegisteredIdentifier($company, new TaxNumber('PL' . random_int(1000000000, 9999999999)), $at));
        $address = new EmailAddress(AddressId::random(), $person, EmailAddressDetails::of('jan@example.com'), [AddressUseType::CONTACT], Validity::from($at));
        $ecotone->getGateway(AddressesGateway::class)->defineAddress(new DefineAddress($person, $address, $at));
        $capability = Capability::forParty($company)->type('SERVICE')->withScope(LocationScope::of('PL-MA'))->validFrom($at)->build();
        $ecotone->getGateway(CapabilitiesGateway::class)->addCapability(new AddCapability($company, $capability, $at));
        $relationship = PartyRelationshipId::random();
        $relationships = $ecotone->getGateway(PartyRelationshipGateway::class);
        $relationships->addPartyRelationship(new AddPartyRelationship($relationship, PartyRole::of($person, Client::asRole()), PartyRole::of($company, HeadOffice::asRole()), RelationshipName::of('customer of'), Validity::from($at), $at));
        $relationships->invalidatePartyRelationship(new InvalidatePartyRelationship($relationship, $at->modify('+1 year'), $at));

        self::assertSame(2, PartyDatabase::eventsOf(Party::STREAM, (string) $person));
        self::assertSame(3, PartyDatabase::eventsOf(Party::STREAM, (string) $company));
        self::assertSame(2, PartyDatabase::eventsOf(PartyRelationship::STREAM, (string) $relationship));

        $storedPerson = $ecotone->getAggregate(Person::class, $person);
        self::assertEquals(new PersonalData('Jan', 'Nowak'), $storedPerson->personalData());
        self::assertEquals([Client::asRole()], $storedPerson->roles());
        self::assertEquals([$passport], $storedPerson->registeredIdentifiers());
        $storedCompany = $ecotone->getAggregate(Organization::class, $company);
        self::assertSame('ACME', $storedCompany->getOrganizationName()?->value);
        self::assertEquals([HeadOffice::asRole()], $storedCompany->roles());
        self::assertEquals([$address], $ecotone->getAggregate(Addresses::class, $person)->asArray());
        self::assertEquals([$capability], $ecotone->getGateway(CapabilitiesGateway::class)->capabilitiesOf($company));
        self::assertEquals($at->modify('+1 year'), $ecotone->getAggregate(PartyRelationship::class, $relationship)->validity()->validTo);
    }

    #[Test]
    public function the_events_the_read_model_and_the_public_event_commit_together_and_a_failure_leaves_none(): void
    {
        $failure = new FailOnPersonRegistered();
        $ecotone = PartyDatabase::bootstrap(extraService: $failure);
        $registered = PartyId::random();
        $failed = PartyId::random();
        $before = PartyDatabase::outboxRows();
        $persons = $ecotone->getGateway(PersonGateway::class);

        $persons->register(new RegisterPerson($registered, new PersonalData('Anna', 'Zapisana'), new \DateTimeImmutable('2026-11-02T09:00:00+00:00')));
        $failure->fail = true;
        try {
            $persons->register(new RegisterPerson($failed, new PersonalData('Adam', 'Wycofany'), new \DateTimeImmutable('2026-11-02T09:05:00+00:00')));
            self::fail('The registration was expected to fail.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Failure after the person was registered.', $exception->getMessage());
        }

        self::assertSame($before + 1, PartyDatabase::outboxRows(), 'only the committed registration left a public event');
        self::assertSame(1, PartyDatabase::eventsOf(Party::STREAM, (string) $registered));
        self::assertSame(0, PartyDatabase::eventsOf(Party::STREAM, (string) $failed), 'the failed registration left no event');
        self::assertNotFalse(PartyDatabase::connection()->fetchOne('SELECT 1 FROM party_parties WHERE party_id = ?', [(string) $registered]));
        self::assertFalse(PartyDatabase::connection()->fetchOne('SELECT 1 FROM party_parties WHERE party_id = ?', [(string) $failed]), 'nor a read model row');
    }

    #[Test]
    public function the_outbox_forwards_every_public_event_as_its_schema_describes(): void
    {
        PartyDatabase::clearOutbox();
        $distributedBus = new RecordingDistributedBus();
        $ecotone = PartyDatabase::bootstrap($distributedBus);

        EveryPublicEvent::publish($ecotone);
        self::assertSame([], $distributedBus->published, 'nothing leaves before the forwarder runs');
        $ecotone->run(OutboxConfig::CHANNEL, ExecutionPollingMetadata::createWithFinishWhenNoMessages()->withStopOnError(true));

        $names = [];
        foreach ($distributedBus->published as $message) {
            $names[] = $message['routingKey'];
            JsonSchemaContract::assertMatches(ContractTest::SCHEMAS . $message['routingKey'] . '.json', json_decode($message['payload'], true, flags: \JSON_THROW_ON_ERROR));
            self::assertSame($message['routingKey'], $message['metadata'][MessageHeaders::PUBLIC_EVENT_NAME]);
            self::assertSame('party', $message['metadata'][MessageHeaders::PUBLIC_EVENT_OWNER]);
        }
        self::assertCount(\count(iterator_to_array(ContractTest::schemas())), array_unique($names), 'every kind of public event travelled');
        self::assertSame(0, PartyDatabase::outboxRows());
    }
}
