<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party;

use ByDomain\ArchIM\Party\Event\RegisteredIdentifierAdded;
use ByDomain\ArchIM\Party\Event\RegisteredIdentifierRemoved;
use ByDomain\ArchIM\Party\Event\RoleAdded;
use ByDomain\ArchIM\Party\Event\RoleRemoved;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRole;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveRole;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\RegisteredIdentifier\Pesel;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierDefiningPolicy\AlwaysAllowRegisteredIdentifierDefiningPolicy;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierDefiningPolicy\RegisteredIdentifierDefiningPolicy;
use ByDomain\ArchIM\Party\Roles\Role;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PartyTest extends TestCase
{
    private const string FIXED_TIME = '2026-04-16 10:00:00';

    private PartyId $partyId;

    protected function setUp(): void
    {
        $this->partyId = PartyId::random();
    }

    #[Test]
    public function should_be_equal_to_party_with_same_id(): void
    {
        // given
        $id = PartyId::random();
        $a = $this->makeParty($id);
        $b = $this->makeParty($id);

        // expect
        $this->assertTrue($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_to_party_with_different_id(): void
    {
        // given
        $a = $this->makeParty(PartyId::random());
        $b = $this->makeParty(PartyId::random());

        // expect
        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_to_non_party(): void
    {
        // given
        $party = $this->makeParty();

        // expect
        $this->assertFalse($party->equals(new \stdClass()));
    }

    #[Test]
    public function should_return_empty_roles_when_none_added(): void
    {
        // given
        $party = $this->makeParty();

        // expect
        $this->assertEmpty($party->roles());
    }

    #[Test]
    public function should_add_role(): void
    {
        // given
        $party = $this->makeParty();

        // when
        $party->addRole(new AddRole($this->partyId, Role::of('subsidiary'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        // then
        $this->assertCount(1, $party->roles());
    }

    #[Test]
    public function should_not_add_duplicate_role(): void
    {
        // given
        $party = $this->makeParty();
        $party->addRole(new AddRole($this->partyId, Role::of('subsidiary'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        // when
        $party->addRole(new AddRole($this->partyId, Role::of('subsidiary'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        // then
        $this->assertCount(1, $party->roles());
    }

    #[Test]
    public function should_store_the_exact_role_that_was_added(): void
    {
        // given
        $party = $this->makeParty();
        $role = Role::of('client');

        // when
        $party->addRole(new AddRole($this->partyId, $role, addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        // then
        $this->assertTrue($party->roles()[0]->equals($role));
    }

    #[Test]
    public function should_add_multiple_distinct_roles(): void
    {
        // given
        $party = $this->makeParty();

        // when
        $party->addRole(new AddRole($this->partyId, Role::of('subsidiary'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $party->addRole(new AddRole($this->partyId, Role::of('client'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $party->addRole(new AddRole($this->partyId, Role::of('head-office'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        // then
        $this->assertCount(3, $party->roles());
    }

    #[Test]
    public function should_not_add_role_already_present_in_initial_state(): void
    {
        // given
        $party = $this->makeParty(roles: [Role::of('subsidiary')]);

        // when
        $party->addRole(new AddRole($this->partyId, Role::of('subsidiary'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        // then
        $this->assertCount(1, $party->roles());
    }

    #[Test]
    public function should_add_new_role_when_party_already_has_different_role(): void
    {
        // given
        $party = $this->makeParty(roles: [Role::of('subsidiary')]);

        // when
        $party->addRole(new AddRole($this->partyId, Role::of('client'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        // then
        $roles = $party->roles();
        $this->assertCount(2, $roles);
        $this->assertTrue($roles[0]->equals(Role::of('subsidiary')));
        $this->assertTrue($roles[1]->equals(Role::of('client')));
    }

    #[Test]
    public function should_remove_role(): void
    {
        // given
        $party = $this->makeParty(roles: [Role::of('subsidiary')]);

        // when
        $party->removeRole(new RemoveRole($this->partyId, Role::of('subsidiary'), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        // then
        $this->assertEmpty($party->roles());
    }

    #[Test]
    public function should_do_nothing_when_removing_non_existent_role(): void
    {
        // given
        $party = $this->makeParty(roles: [Role::of('subsidiary')]);

        // when
        $events = $party->removeRole(new RemoveRole($this->partyId, Role::of('client'), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        // then
        $this->assertEmpty($events);
        $this->assertCount(1, $party->roles());
    }

    #[Test]
    public function should_remove_one_of_multiple_roles(): void
    {
        // given
        $party = $this->makeParty(roles: [Role::of('subsidiary'), Role::of('client')]);

        // when
        $party->removeRole(new RemoveRole($this->partyId, Role::of('subsidiary'), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        // then
        $roles = $party->roles();
        $this->assertCount(1, $roles);
        $this->assertTrue($roles[0]->equals(Role::of('client')));
    }

    #[Test]
    public function should_return_empty_registered_identifiers_when_none_added(): void
    {
        $party = $this->makeParty();

        $this->assertEmpty($party->registeredIdentifiers());
    }

    #[Test]
    public function should_add_registered_identifier(): void
    {
        $party = $this->makeParty();

        $party->addRegisteredIdentifier(new AddRegisteredIdentifier($this->partyId, new Pesel('1234567890'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertCount(1, $party->registeredIdentifiers());
    }

    #[Test]
    public function should_not_add_duplicate_registered_identifier(): void
    {
        $party = $this->makeParty();
        $identifier = new Pesel('1234567890');

        $party->addRegisteredIdentifier(new AddRegisteredIdentifier($this->partyId, $identifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $party->addRegisteredIdentifier(new AddRegisteredIdentifier($this->partyId, $identifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertCount(1, $party->registeredIdentifiers());
    }

    #[Test]
    public function should_store_the_exact_registered_identifier_that_was_added(): void
    {
        $party = $this->makeParty();

        $party->addRegisteredIdentifier(new AddRegisteredIdentifier($this->partyId, new Pesel('1234567890'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $result = $party->registeredIdentifiers()[0];
        $this->assertSame('PESEL', $result->type()->value);
        $this->assertSame('1234567890', (string) $result);
    }

    #[Test]
    public function should_add_multiple_distinct_registered_identifiers(): void
    {
        $party = $this->makeParty();

        $party->addRegisteredIdentifier(new AddRegisteredIdentifier($this->partyId, new Pesel('1234567890'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $party->addRegisteredIdentifier(new AddRegisteredIdentifier($this->partyId, new Pesel('0987654321'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertCount(2, $party->registeredIdentifiers());
    }

    #[Test]
    public function should_not_add_registered_identifier_already_present_in_initial_state(): void
    {
        $identifier = new Pesel('1234567890');
        $party = $this->makeParty(registeredIdentifiers: [$identifier]);

        $party->addRegisteredIdentifier(new AddRegisteredIdentifier($this->partyId, $identifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertCount(1, $party->registeredIdentifiers());
    }

    #[Test]
    public function should_remove_registered_identifier(): void
    {
        $identifier = new Pesel('1234567890');
        $party = $this->makeParty(registeredIdentifiers: [$identifier]);

        $party->removeRegisteredIdentifier(new RemoveRegisteredIdentifier($this->partyId, $identifier, removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertEmpty($party->registeredIdentifiers());
    }

    #[Test]
    public function should_do_nothing_when_removing_non_existent_registered_identifier(): void
    {
        $party = $this->makeParty(registeredIdentifiers: [new Pesel('1234567890')]);

        $events = $party->removeRegisteredIdentifier(new RemoveRegisteredIdentifier($this->partyId, new Pesel('0987654321'), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertEmpty($events);
        $this->assertCount(1, $party->registeredIdentifiers());
    }

    #[Test]
    public function should_remove_one_of_multiple_registered_identifiers(): void
    {
        $gln = new Pesel('1234567890');
        $secondIdentifier = new Pesel('0987654321');
        $party = $this->makeParty(registeredIdentifiers: [$gln, $secondIdentifier]);

        $party->removeRegisteredIdentifier(new RemoveRegisteredIdentifier($this->partyId, $gln, removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $identifiers = $party->registeredIdentifiers();
        $this->assertCount(1, $identifiers);
        $this->assertSame('0987654321', (string) $identifiers[0]);
    }

    private function makeParty(
        ?PartyId $id = null,
        array $roles = [],
        array $registeredIdentifiers = [],
    ): Party {
        $id ??= $this->partyId;

        return new class ($id, $roles, $registeredIdentifiers) extends Party {
            /**
             * @param Role[]                 $roles
             * @param RegisteredIdentifier[] $registeredIdentifiers
             */
            public function __construct(
                public PartyId $partyId,
                public array $roles,
                public array $registeredIdentifiers,
            ) {}

            public function addRegisteredIdentifier(AddRegisteredIdentifier $command, RegisteredIdentifierDefiningPolicy $policy = new AlwaysAllowRegisteredIdentifierDefiningPolicy()): array
            {
                $events = parent::addRegisteredIdentifier($command, $policy);
                foreach ($events as $event) {
                    if ($event instanceof RegisteredIdentifierAdded) {
                        $this->applyRegisteredIdentifierWasAdded($event);
                    }
                }

                return $events;
            }

            public function addRole(AddRole $command): array
            {
                $events = parent::addRole($command);
                foreach ($events as $event) {
                    if ($event instanceof RoleAdded) {
                        $this->applyRoleWasAdded($event);
                    }
                }

                return $events;
            }

            public function removeRegisteredIdentifier(RemoveRegisteredIdentifier $command): array
            {
                $events = parent::removeRegisteredIdentifier($command);
                foreach ($events as $event) {
                    if ($event instanceof RegisteredIdentifierRemoved) {
                        $this->applyRegisteredIdentifierWasRemoved($event);
                    }
                }

                return $events;
            }

            public function removeRole(RemoveRole $command): array
            {
                $events = parent::removeRole($command);
                foreach ($events as $event) {
                    if ($event instanceof RoleRemoved) {
                        $this->applyRoleWasRemoved($event);
                    }
                }

                return $events;
            }
        };
    }
}
