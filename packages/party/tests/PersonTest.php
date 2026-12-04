<?php

declare(strict_types=1);

namespace ArchIM\Party;

use ArchIM\Party\Event\PersonalDataUpdated;
use ArchIM\Party\Event\PersonRegistered;
use ArchIM\Party\Event\RegisteredIdentifierAdded;
use ArchIM\Party\Event\RegisteredIdentifierRemoved;
use ArchIM\Party\Event\RoleAdded;
use ArchIM\Party\Event\RoleRemoved;
use ArchIM\Party\Person\PersonalData;
use ArchIM\Party\PublishedLanguage\Command\AddRegisteredIdentifier;
use ArchIM\Party\PublishedLanguage\Command\AddRole;
use ArchIM\Party\PublishedLanguage\Command\RegisterPerson;
use ArchIM\Party\PublishedLanguage\Command\RemoveRegisteredIdentifier;
use ArchIM\Party\PublishedLanguage\Command\RemoveRole;
use ArchIM\Party\PublishedLanguage\Command\UpdatePersonalData;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\PublishedLanguage\PersonGateway;
use ArchIM\Party\RegisteredIdentifier\PassportNumber;
use ArchIM\Party\RegisteredIdentifier\Pesel;
use ArchIM\Party\RegisteredIdentifier\TaxNumber;
use ArchIM\Party\Roles\Client;
use ArchIM\Party\Roles\Role;
use ArchIM\Testing\FlowTestSupportMother;
use ArchIM\Validity;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PersonTest extends TestCase
{
    private const string FIXED_TIME = '2026-04-16 10:00:00';

    #[Test]
    public function should_emit_person_registered_event(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $personalData = PersonalData::from('John', 'Smith');

        $ecotone->sendCommandWithRoutingKey(
            PersonGateway::REGISTER_PERSON,
            new RegisterPerson(
                partyId: $partyId,
                personalData: $personalData,
                registeredAt: new \DateTimeImmutable(self::FIXED_TIME),
            ),
        );

        self::assertEquals(
            [
                new PersonRegistered(
                    partyId: $partyId,
                    personalData: $personalData,
                    roles: [],
                    registeredIdentifiers: [],
                    registeredAt: new \DateTimeImmutable(self::FIXED_TIME),
                ),
            ],
            PrivateEvents::recordedBy($ecotone),
        );

        $person = $ecotone->getAggregate(Person::class, $partyId);
        self::assertTrue($person->personalData()->equals($personalData));
    }

    #[Test]
    public function should_register_person_with_roles(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $client = new Role(new Client());

        $ecotone->sendCommandWithRoutingKey(
            PersonGateway::REGISTER_PERSON,
            new RegisterPerson(
                partyId: $partyId,
                personalData: PersonalData::from('John', 'Smith'),
                roles: [$client],
                registeredAt: new \DateTimeImmutable(self::FIXED_TIME),
            ),
        );

        $events = PrivateEvents::recordedBy($ecotone);
        self::assertEquals([$client], $events[0]->roles);

        $person = $ecotone->getAggregate(Person::class, $partyId);
        self::assertCount(1, $person->roles());
    }

    #[Test]
    public function should_deduplicate_roles(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $client = new Role(new Client());

        $ecotone->sendCommandWithRoutingKey(
            PersonGateway::REGISTER_PERSON,
            new RegisterPerson(
                partyId: PartyId::random(),
                personalData: PersonalData::from('John', 'Smith'),
                roles: [$client, $client],
                registeredAt: new \DateTimeImmutable(self::FIXED_TIME),
            ),
        );

        self::assertCount(1, PrivateEvents::recordedBy($ecotone)[0]->roles);
    }

    #[Test]
    public function should_deduplicate_registered_identifiers_by_type_and_value(): void
    {
        $ecotone = $this->bootstrapEcotone();

        $ecotone->sendCommandWithRoutingKey(
            PersonGateway::REGISTER_PERSON,
            new RegisterPerson(
                partyId: PartyId::random(),
                personalData: PersonalData::from('John', 'Smith'),
                registeredIdentifiers: [new Pesel('85010112345'), new Pesel('85010112345'), new Pesel('90020254321'), new TaxNumber('85010112345')],
                registeredAt: new \DateTimeImmutable(self::FIXED_TIME),
            ),
        );

        self::assertEquals(
            [new Pesel('85010112345'), new Pesel('90020254321'), new TaxNumber('85010112345')],
            PrivateEvents::recordedBy($ecotone)[0]->registeredIdentifiers,
        );
    }

    #[Test]
    public function should_emit_personal_data_updated_event_when_data_changes(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $oldData = PersonalData::from('John', 'Smith');
        $newData = PersonalData::from('Jane', 'Doe');

        $ecotone->sendCommandWithRoutingKey(PersonGateway::REGISTER_PERSON, new RegisterPerson(partyId: $partyId, personalData: $oldData, registeredAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(PersonGateway::UPDATE_PERSONAL_DATA, new UpdatePersonalData(partyId: $partyId, personalData: $newData, updatedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertEquals(
            [
                new PersonalDataUpdated(
                    partyId: $partyId,
                    personalData: $newData,
                    updatedAt: new \DateTimeImmutable(self::FIXED_TIME),
                ),
            ],
            PrivateEvents::recordedBy($ecotone),
        );

        $person = $ecotone->getAggregate(Person::class, $partyId);
        self::assertTrue($person->personalData()->equals($newData));
    }

    #[Test]
    public function should_not_emit_event_when_personal_data_unchanged(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $ecotone->sendCommandWithRoutingKey(
            PersonGateway::REGISTER_PERSON,
            new RegisterPerson(
                partyId: $partyId,
                personalData: PersonalData::from('John', 'Smith'),
                registeredAt: new \DateTimeImmutable(self::FIXED_TIME),
            ),
        );
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(
            PersonGateway::UPDATE_PERSONAL_DATA,
            new UpdatePersonalData(
                partyId: $partyId,
                personalData: PersonalData::from('John', 'Smith'),
                updatedAt: new \DateTimeImmutable(self::FIXED_TIME),
            ),
        );

        self::assertCount(0, PrivateEvents::recordedBy($ecotone));
    }


    #[Test]
    public function should_add_role_to_person(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $ecotone->sendCommandWithRoutingKey(PersonGateway::REGISTER_PERSON, new RegisterPerson(partyId: $partyId, personalData: PersonalData::from('John', 'Smith'), registeredAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(PersonGateway::ADD_ROLE, new AddRole($partyId, Role::of('client'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $roles = $ecotone->getAggregate(Person::class, $partyId)->roles();
        $this->assertCount(1, $roles);
        $this->assertTrue($roles[0]->equals(Role::of('client')));
    }

    #[Test]
    public function should_not_add_duplicate_role_to_person(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $ecotone->sendCommandWithRoutingKey(PersonGateway::REGISTER_PERSON, new RegisterPerson(partyId: $partyId, personalData: PersonalData::from('John', 'Smith'), registeredAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(PersonGateway::ADD_ROLE, new AddRole($partyId, Role::of('client'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(PersonGateway::ADD_ROLE, new AddRole($partyId, Role::of('client'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertCount(1, $ecotone->getAggregate(Person::class, $partyId)->roles());
    }

    #[Test]
    public function should_restore_role_from_event_history(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $this->seedPerson($ecotone, $partyId, [
            new RoleAdded($partyId, Role::of('client'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        ]);

        $roles = $ecotone->getAggregate(Person::class, $partyId)->roles();
        $this->assertCount(1, $roles);
        $this->assertTrue($roles[0]->equals(Role::of('client')));
    }

    #[Test]
    public function should_remove_role_from_person(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $this->seedPerson($ecotone, $partyId, [
            new RoleAdded($partyId, Role::of('client'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        ]);

        $ecotone->sendCommandWithRoutingKey(PersonGateway::REMOVE_ROLE, new RemoveRole($partyId, Role::of('client'), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertEmpty($ecotone->getAggregate(Person::class, $partyId)->roles());
    }

    #[Test]
    public function should_do_nothing_when_removing_non_existent_role_from_person(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $this->seedPerson($ecotone, $partyId, [
            new RoleAdded($partyId, Role::of('client'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        ]);
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(PersonGateway::REMOVE_ROLE, new RemoveRole($partyId, Role::of('subsidiary'), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertEmpty(PrivateEvents::recordedBy($ecotone));
        $this->assertCount(1, $ecotone->getAggregate(Person::class, $partyId)->roles());
    }

    #[Test]
    public function should_restore_removed_role_from_event_history(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $this->seedPerson($ecotone, $partyId, [
            new RoleAdded($partyId, Role::of('client'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
            new RoleAdded($partyId, Role::of('subsidiary'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
            new RoleRemoved($partyId, Role::of('client'), removedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        ]);

        $roles = $ecotone->getAggregate(Person::class, $partyId)->roles();
        $this->assertCount(1, $roles);
        $this->assertTrue($roles[0]->equals(Role::of('subsidiary')));
    }

    #[Test]
    public function should_add_registered_identifier_to_person(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $identifier = new PassportNumber('1234', Validity::always());

        $ecotone->sendCommandWithRoutingKey(PersonGateway::REGISTER_PERSON, new RegisterPerson(partyId: $partyId, personalData: PersonalData::from('John', 'Smith'), registeredAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(PersonGateway::ADD_REGISTERED_IDENTIFIER, new AddRegisteredIdentifier($partyId, $identifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $identifiers = $ecotone->getAggregate(Person::class, $partyId)->registeredIdentifiers();
        $this->assertCount(1, $identifiers);
        $this->assertSame('PASSPORT', $identifiers[0]->type()->value);
        $this->assertSame('1234', (string) $identifiers[0]);
    }

    #[Test]
    public function should_not_add_duplicate_registered_identifier_to_person(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $identifier = new PassportNumber('1234', Validity::always());

        $ecotone->sendCommandWithRoutingKey(PersonGateway::REGISTER_PERSON, new RegisterPerson(partyId: $partyId, personalData: PersonalData::from('John', 'Smith'), registeredAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(PersonGateway::ADD_REGISTERED_IDENTIFIER, new AddRegisteredIdentifier($partyId, $identifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(PersonGateway::ADD_REGISTERED_IDENTIFIER, new AddRegisteredIdentifier($partyId, $identifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertSame([], PrivateEvents::recordedBy($ecotone), 'adding the same identifier again is idempotent');
        $this->assertCount(1, $ecotone->getAggregate(Person::class, $partyId)->registeredIdentifiers());
    }


    #[Test]
    public function should_restore_registered_identifier_from_event_history_for_person(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $identifier = new Pesel('1234567890');

        $this->seedPerson($ecotone, $partyId, [
            new RegisteredIdentifierAdded($partyId, $identifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        ]);

        $identifiers = $ecotone->getAggregate(Person::class, $partyId)->registeredIdentifiers();
        $this->assertCount(1, $identifiers);
        $this->assertSame('PESEL', $identifiers[0]->type()->value);
    }

    #[Test]
    public function should_remove_registered_identifier_from_person(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $identifier = new Pesel('1234567890');

        $this->seedPerson($ecotone, $partyId, [
            new RegisteredIdentifierAdded($partyId, $identifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        ]);
        $ecotone->sendCommandWithRoutingKey(PersonGateway::REMOVE_REGISTERED_IDENTIFIER, new RemoveRegisteredIdentifier($partyId, $identifier, removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertEmpty($ecotone->getAggregate(Person::class, $partyId)->registeredIdentifiers());
    }

    #[Test]
    public function should_do_nothing_when_removing_non_existent_registered_identifier_from_person(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $this->seedPerson($ecotone, $partyId, [
            new RegisteredIdentifierAdded($partyId, new Pesel('1234567890'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        ]);
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(PersonGateway::REMOVE_REGISTERED_IDENTIFIER, new RemoveRegisteredIdentifier($partyId, new Pesel('0987654321'), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertEmpty(PrivateEvents::recordedBy($ecotone));
        $this->assertCount(1, $ecotone->getAggregate(Person::class, $partyId)->registeredIdentifiers());
    }

    #[Test]
    public function should_restore_removed_registered_identifier_from_event_history_for_person(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $gln = new Pesel('1234567890');
        $secondIdentifier = new Pesel('0987654321');

        $this->seedPerson($ecotone, $partyId, [
            new RegisteredIdentifierAdded($partyId, $gln, addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
            new RegisteredIdentifierAdded($partyId, $secondIdentifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
            new RegisteredIdentifierRemoved($partyId, $gln, removedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        ]);

        $identifiers = $ecotone->getAggregate(Person::class, $partyId)->registeredIdentifiers();
        $this->assertCount(1, $identifiers);
        $this->assertSame('0987654321', (string) $identifiers[0]);
    }

    /**
     * @param list<object> $extraEvents
     */
    private function seedPerson(FlowTestSupport $ecotone, PartyId $partyId, array $extraEvents = []): void
    {
        $ecotone->withEventsFor(
            identifiers: $partyId,
            aggregateClass: Person::class,
            events: [
                new PersonRegistered(
                    partyId: $partyId,
                    personalData: PersonalData::from('John', 'Smith'),
                    roles: [],
                    registeredIdentifiers: [],
                    registeredAt: new \DateTimeImmutable(self::FIXED_TIME),
                ),
                ...$extraEvents,
            ],
        );
    }

    private function bootstrapEcotone(): FlowTestSupport
    {
        return FlowTestSupportMother::createBuilder()
            ->withContainer([
                ...PartyServices::all(),
            ])
            ->withInMemoryEventSourcedRepository()
            ->withClassesToResolve(PartyServices::modelClasses())
            ->build()
        ;
    }
}
