<?php

declare(strict_types=1);

namespace ArchIM\Party;

use ArchIM\Party\Event\OrganizationNameDefined;
use ArchIM\Party\Event\OrganizationNameInvalidated;
use ArchIM\Party\Event\OrganizationNameUpdated;
use ArchIM\Party\Event\OrganizationRegistered;
use ArchIM\Party\Event\RegisteredIdentifierAdded;
use ArchIM\Party\Event\RegisteredIdentifierRemoved;
use ArchIM\Party\Event\RoleAdded;
use ArchIM\Party\Event\RoleRemoved;
use ArchIM\Party\Organization\OrganizationName;
use ArchIM\Party\Organization\OrganizationNameUse;
use ArchIM\Party\PublishedLanguage\Command\AddRegisteredIdentifier;
use ArchIM\Party\PublishedLanguage\Command\AddRole;
use ArchIM\Party\PublishedLanguage\Command\DefineOrganizationName;
use ArchIM\Party\PublishedLanguage\Command\InvalidateOrganizationName;
use ArchIM\Party\PublishedLanguage\Command\RegisterCompany;
use ArchIM\Party\PublishedLanguage\Command\RemoveRegisteredIdentifier;
use ArchIM\Party\PublishedLanguage\Command\RemoveRole;
use ArchIM\Party\PublishedLanguage\OrganizationGateway;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\RegisteredIdentifier\Pesel;
use ArchIM\Party\Roles\HeadOffice;
use ArchIM\Party\Roles\Role;
use ArchIM\Testing\FlowTestSupportMother;
use ArchIM\Validity;
use Assert\InvalidArgumentException;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class OrganizationTest extends TestCase
{
    private const string FIXED_TIME = '2026-04-17 10:00:00';

    #[Test]
    public function should_emit_organization_registered_event(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $name = OrganizationName::of('Acme Ltd', OrganizationNameUse::general);
        $legal = OrganizationName::of('Acme LLC', OrganizationNameUse::legalForm);

        $ecotone->sendCommandWithRoutingKey(
            OrganizationGateway::REGISTER_ORGANIZATION,
            new RegisterCompany($partyId, [$name, $legal], new \DateTimeImmutable(self::FIXED_TIME)),
        );

        self::assertEquals(
            [
                new OrganizationRegistered(
                    partyId: $partyId,
                    organizationNames: [$name, $legal],
                    roles: [],
                    registeredIdentifiers: [],
                    registeredAt: new \DateTimeImmutable(self::FIXED_TIME),
                ),
            ],
            PrivateEvents::recordedBy($ecotone),
        );

        $org = $ecotone->getAggregate(Organization::class, $partyId);
        self::assertTrue($org->getOrganizationName(new \DateTimeImmutable(self::FIXED_TIME))->equals($name));
        self::assertCount(1, $org->getOtherOrganizationNames(new \DateTimeImmutable(self::FIXED_TIME)));
        self::assertTrue($org->getOtherOrganizationNames(new \DateTimeImmutable(self::FIXED_TIME))[0]->equals($legal));
    }

    #[Test]
    public function should_register_with_only_general_name(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $name = OrganizationName::of('Acme Ltd', OrganizationNameUse::general);

        $ecotone->sendCommandWithRoutingKey(
            OrganizationGateway::REGISTER_ORGANIZATION,
            new RegisterCompany($partyId, [$name], new \DateTimeImmutable(self::FIXED_TIME)),
        );

        $org = $ecotone->getAggregate(Organization::class, $partyId);
        self::assertTrue($org->getOrganizationName(new \DateTimeImmutable(self::FIXED_TIME))->equals($name));
        self::assertEmpty($org->getOtherOrganizationNames(new \DateTimeImmutable(self::FIXED_TIME)));
    }

    #[Test]
    public function should_register_company_with_roles(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $name = OrganizationName::of('Acme Ltd', OrganizationNameUse::general);
        $role = new Role(new HeadOffice());

        $ecotone->sendCommandWithRoutingKey(
            OrganizationGateway::REGISTER_ORGANIZATION,
            new RegisterCompany(
                partyId: $partyId,
                organizationNames: [$name],
                roles: [$role],
                registeredAt: new \DateTimeImmutable(self::FIXED_TIME),
            ),
        );

        self::assertEquals(
            [
                new OrganizationRegistered(
                    partyId: $partyId,
                    organizationNames: [$name],
                    roles: [$role],
                    registeredIdentifiers: [],
                    registeredAt: new \DateTimeImmutable(self::FIXED_TIME),
                ),
            ],
            PrivateEvents::recordedBy($ecotone),
        );
    }

    #[Test]
    public function should_emit_organization_name_added_when_use_has_no_current_name(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $general = OrganizationName::of('Acme', OrganizationNameUse::general);
        $this->seedOrganization($ecotone, $partyId, [$general]);

        $newLegal = OrganizationName::of('Acme Ltd', OrganizationNameUse::legalForm);

        $ecotone->sendCommandWithRoutingKey(
            OrganizationGateway::SET_ORGANIZATION_NAME,
            new DefineOrganizationName($partyId, $newLegal, new \DateTimeImmutable(self::FIXED_TIME)),
        );

        self::assertEquals(
            [
                new OrganizationNameDefined(
                    partyId: $partyId,
                    organizationName: $newLegal,
                    definedAt: new \DateTimeImmutable(self::FIXED_TIME),
                ),
            ],
            PrivateEvents::recordedBy($ecotone),
        );

        $org = $ecotone->getAggregate(Organization::class, $partyId);
        self::assertCount(1, $org->getOtherOrganizationNames(new \DateTimeImmutable(self::FIXED_TIME)));
        self::assertTrue($org->getOtherOrganizationNames(new \DateTimeImmutable(self::FIXED_TIME))[0]->equals($newLegal));
    }

    #[Test]
    public function should_emit_organization_name_updated_when_use_has_current_name(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $original = OrganizationName::of('Acme Ltd', OrganizationNameUse::general);
        $this->seedOrganization($ecotone, $partyId, [$original]);

        $newValidity = new Validity(
            validFrom: new \DateTimeImmutable('2026-01-01'),
            validTo: new \DateTimeImmutable()->setTimestamp(PHP_INT_MAX),
        );
        $updated = new OrganizationName('Acme Corp', OrganizationNameUse::general, $newValidity);

        $ecotone->sendCommandWithRoutingKey(
            OrganizationGateway::SET_ORGANIZATION_NAME,
            new DefineOrganizationName($partyId, $updated, new \DateTimeImmutable(self::FIXED_TIME)),
        );

        self::assertEquals(
            [
                new OrganizationNameUpdated(
                    partyId: $partyId,
                    organizationName: $updated,
                    updatedAt: new \DateTimeImmutable(self::FIXED_TIME),
                ),
            ],
            PrivateEvents::recordedBy($ecotone),
        );

        self::assertTrue(
            $ecotone->getAggregate(Organization::class, $partyId)->getOrganizationName(new \DateTimeImmutable(self::FIXED_TIME))->equals($updated),
        );
    }

    #[Test]
    public function get_organization_name_returns_null_when_general_name_is_expired(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $expired = new OrganizationName(
            'Acme Ltd',
            OrganizationNameUse::general,
            new Validity(
                validFrom: new \DateTimeImmutable('2020-01-01'),
                validTo: new \DateTimeImmutable('2021-01-01'),
            ),
        );

        $this->seedOrganization($ecotone, $partyId, [$expired]);

        self::assertNull($ecotone->getAggregate(Organization::class, $partyId)->getOrganizationName(new \DateTimeImmutable(self::FIXED_TIME)));
    }

    #[Test]
    public function get_other_organization_names_excludes_expired_and_general_names(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $general = OrganizationName::of('Acme', OrganizationNameUse::general);
        $currentLegal = OrganizationName::of('Acme Ltd', OrganizationNameUse::legalForm);

        $this->seedOrganization($ecotone, $partyId, [$general, $currentLegal]);

        $result = $ecotone->getAggregate(Organization::class, $partyId)->getOtherOrganizationNames(new \DateTimeImmutable(self::FIXED_TIME));
        self::assertCount(1, $result);
        self::assertTrue($result[0]->equals($currentLegal));
    }

    #[Test]
    public function should_emit_nothing_when_set_organization_name_is_identical_to_current(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $existing = OrganizationName::of('Acme Ltd', OrganizationNameUse::general);
        $this->seedOrganization($ecotone, $partyId, [$existing]);

        $ecotone->sendCommandWithRoutingKey(
            OrganizationGateway::SET_ORGANIZATION_NAME,
            new DefineOrganizationName($partyId, OrganizationName::of('Acme Ltd', OrganizationNameUse::general), new \DateTimeImmutable(self::FIXED_TIME)),
        );

        self::assertCount(0, PrivateEvents::recordedBy($ecotone));
    }

    /**
     * The name the use holds is compared whatever its validity, so that setting it again records nothing also when it
     * is not valid when the command is carried out: one that starts later, or one that already ended.
     *
     * @return iterable<string, array{Validity}>
     */
    public static function namesNotValidNow(): iterable
    {
        yield 'starting later' => [Validity::from(new \DateTimeImmutable('2027-01-01T00:00:00+00:00'))];
        yield 'already ended' => [Validity::between(new \DateTimeImmutable('2020-01-01T00:00:00+00:00'), new \DateTimeImmutable('2021-01-01T00:00:00+00:00'))];
    }

    #[Test]
    #[DataProvider('namesNotValidNow')]
    public function should_emit_nothing_when_a_name_not_valid_now_is_set_again(Validity $validity): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $this->seedOrganization($ecotone, $partyId, [OrganizationName::of('Acme', OrganizationNameUse::general)]);
        $legal = new OrganizationName('Acme Ltd', OrganizationNameUse::legalForm, $validity);
        $set = new DefineOrganizationName($partyId, $legal, new \DateTimeImmutable(self::FIXED_TIME));

        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::SET_ORGANIZATION_NAME, $set);
        self::assertEquals([new OrganizationNameDefined($partyId, $legal, new \DateTimeImmutable(self::FIXED_TIME))], PrivateEvents::recordedBy($ecotone));

        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::SET_ORGANIZATION_NAME, $set);
        self::assertSame([], PrivateEvents::recordedBy($ecotone));
    }

    /** Whether the use has a name to update is decided at the command's moment, not at the wall clock's. */
    #[Test]
    public function should_update_a_name_valid_when_the_command_is_carried_out(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $endsBeforeTheWallClock = new OrganizationName('Acme', OrganizationNameUse::general, Validity::until(new \DateTimeImmutable('2026-06-01T00:00:00+00:00')));
        $this->seedOrganization($ecotone, $partyId, [$endsBeforeTheWallClock]);
        $renamed = OrganizationName::of('Acme Corp', OrganizationNameUse::general);

        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::SET_ORGANIZATION_NAME, new DefineOrganizationName($partyId, $renamed, new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertEquals([new OrganizationNameUpdated($partyId, $renamed, new \DateTimeImmutable(self::FIXED_TIME))], PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function should_reject_register_with_duplicate_organization_name_uses(): void
    {
        $partyId = PartyId::random();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('organizationNames must have unique OrganizationNameUse values');

        new RegisterCompany(
            partyId: $partyId,
            organizationNames: [
                OrganizationName::of('Acme', OrganizationNameUse::general),
                OrganizationName::of('Acme Ltd', OrganizationNameUse::general),
            ],
            registeredAt: new \DateTimeImmutable(self::FIXED_TIME),
        );
    }



    #[Test]
    public function should_add_role_to_organization(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::REGISTER_ORGANIZATION, new RegisterCompany($partyId, [OrganizationName::of('Acme', OrganizationNameUse::general)], registeredAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::ADD_ROLE, new AddRole($partyId, Role::of('subsidiary'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $roles = $ecotone->getAggregate(Organization::class, $partyId)->roles();
        $this->assertCount(1, $roles);
        $this->assertTrue($roles[0]->equals(Role::of('subsidiary')));
    }

    #[Test]
    public function should_not_add_duplicate_role_to_organization(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::REGISTER_ORGANIZATION, new RegisterCompany($partyId, [OrganizationName::of('Acme', OrganizationNameUse::general)], registeredAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::ADD_ROLE, new AddRole($partyId, Role::of('subsidiary'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::ADD_ROLE, new AddRole($partyId, Role::of('subsidiary'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertCount(1, $ecotone->getAggregate(Organization::class, $partyId)->roles());
    }

    #[Test]
    public function should_restore_role_from_event_history(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $this->seedOrganization(
            $ecotone,
            $partyId,
            [OrganizationName::of('Acme', OrganizationNameUse::general)],
            [new RoleAdded($partyId, Role::of('subsidiary'), addedAt: new \DateTimeImmutable(self::FIXED_TIME))],
        );

        $roles = $ecotone->getAggregate(Organization::class, $partyId)->roles();
        $this->assertCount(1, $roles);
        $this->assertTrue($roles[0]->equals(Role::of('subsidiary')));
    }

    #[Test]
    public function should_remove_role_from_organization(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $this->seedOrganization(
            $ecotone,
            $partyId,
            [OrganizationName::of('Acme', OrganizationNameUse::general)],
            [new RoleAdded($partyId, Role::of('subsidiary'), addedAt: new \DateTimeImmutable(self::FIXED_TIME))],
        );

        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::REMOVE_ROLE, new RemoveRole($partyId, Role::of('subsidiary'), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertEmpty($ecotone->getAggregate(Organization::class, $partyId)->roles());
    }

    #[Test]
    public function should_do_nothing_when_removing_non_existent_role_from_organization(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $this->seedOrganization(
            $ecotone,
            $partyId,
            [
                OrganizationName::of('Acme', OrganizationNameUse::general),
            ],
            [
                new RoleAdded($partyId, Role::of('subsidiary'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
            ],
        );
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::REMOVE_ROLE, new RemoveRole($partyId, Role::of('client'), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertEmpty(PrivateEvents::recordedBy($ecotone));
        $this->assertCount(1, $ecotone->getAggregate(Organization::class, $partyId)->roles());
    }

    #[Test]
    public function should_restore_removed_role_from_event_history(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $this->seedOrganization(
            $ecotone,
            $partyId,
            [
                OrganizationName::of('Acme', OrganizationNameUse::general),
            ],
            [
                new RoleAdded($partyId, Role::of('subsidiary'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
                new RoleAdded($partyId, Role::of('client'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
                new RoleRemoved($partyId, Role::of('subsidiary'), removedAt: new \DateTimeImmutable(self::FIXED_TIME)),
            ],
        );

        $roles = $ecotone->getAggregate(Organization::class, $partyId)->roles();
        $this->assertCount(1, $roles);
        $this->assertTrue($roles[0]->equals(Role::of('client')));
    }

    #[Test]
    public function should_add_registered_identifier_to_organization(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $identifier = new Pesel('1234567890');

        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::REGISTER_ORGANIZATION, new RegisterCompany($partyId, [OrganizationName::of('Acme', OrganizationNameUse::general)], registeredAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::ADD_REGISTERED_IDENTIFIER, new AddRegisteredIdentifier($partyId, $identifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $identifiers = $ecotone->getAggregate(Organization::class, $partyId)->registeredIdentifiers();
        $this->assertCount(1, $identifiers);
        $this->assertSame('PESEL', $identifiers[0]->type()->value);
        $this->assertSame('1234567890', (string) $identifiers[0]);
    }

    #[Test]
    public function should_not_add_duplicate_registered_identifier_to_organization(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $identifier = new Pesel('1234567890');

        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::REGISTER_ORGANIZATION, new RegisterCompany($partyId, [OrganizationName::of('Acme', OrganizationNameUse::general)], registeredAt: new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::ADD_REGISTERED_IDENTIFIER, new AddRegisteredIdentifier($partyId, $identifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::ADD_REGISTERED_IDENTIFIER, new AddRegisteredIdentifier($partyId, $identifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertSame([], PrivateEvents::recordedBy($ecotone), 'adding the same identifier again is idempotent');
        $this->assertCount(1, $ecotone->getAggregate(Organization::class, $partyId)->registeredIdentifiers());
    }

    #[Test]
    public function should_restore_registered_identifier_from_event_history_for_organization(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $identifier = new Pesel('1234567890');

        $this->seedOrganization(
            $ecotone,
            $partyId,
            [
                OrganizationName::of('Acme', OrganizationNameUse::general),
            ],
            [new RegisteredIdentifierAdded($partyId, $identifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME))],
        );

        $identifiers = $ecotone->getAggregate(Organization::class, $partyId)->registeredIdentifiers();
        $this->assertCount(1, $identifiers);
        $this->assertSame('PESEL', $identifiers[0]->type()->value);
    }

    #[Test]
    public function should_remove_registered_identifier_from_organization(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $identifier = new Pesel('1234567890');

        $this->seedOrganization(
            $ecotone,
            $partyId,
            [OrganizationName::of('Acme', OrganizationNameUse::general)],
            [
                new RegisteredIdentifierAdded($partyId, $identifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
            ],
        );
        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::REMOVE_REGISTERED_IDENTIFIER, new RemoveRegisteredIdentifier($partyId, $identifier, removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertEmpty($ecotone->getAggregate(Organization::class, $partyId)->registeredIdentifiers());
    }

    #[Test]
    public function should_do_nothing_when_removing_non_existent_registered_identifier_from_organization(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();

        $this->seedOrganization(
            $ecotone,
            $partyId,
            [
                OrganizationName::of('Acme', OrganizationNameUse::general),
            ],
            [
                new RegisteredIdentifierAdded($partyId, new Pesel('1234567890'), addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
            ],
        );
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::REMOVE_REGISTERED_IDENTIFIER, new RemoveRegisteredIdentifier($partyId, new Pesel('0987654321'), removedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        $this->assertEmpty(PrivateEvents::recordedBy($ecotone));
        $this->assertCount(1, $ecotone->getAggregate(Organization::class, $partyId)->registeredIdentifiers());
    }

    #[Test]
    public function should_restore_removed_registered_identifier_from_event_history_for_organization(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $gln = new Pesel('1234567890');
        $secondIdentifier = new Pesel('0987654321');

        $this->seedOrganization(
            $ecotone,
            $partyId,
            [
                OrganizationName::of('Acme', OrganizationNameUse::general),
            ],
            [
                new RegisteredIdentifierAdded($partyId, $gln, addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
                new RegisteredIdentifierAdded($partyId, $secondIdentifier, addedAt: new \DateTimeImmutable(self::FIXED_TIME)),
                new RegisteredIdentifierRemoved($partyId, $gln, removedAt: new \DateTimeImmutable(self::FIXED_TIME)),
            ],
        );

        $identifiers = $ecotone->getAggregate(Organization::class, $partyId)->registeredIdentifiers();
        $this->assertCount(1, $identifiers);
        $this->assertSame('PESEL', $identifiers[0]->type()->value);
    }









    /**
     * @param OrganizationName[] $organizationNames
     */
    #[Test]
    public function should_keep_organization_name_valid_until_its_business_end_not_until_the_operation_date(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $general = OrganizationName::of('Acme', OrganizationNameUse::general);
        $this->seedOrganization($ecotone, $partyId, [$general]);
        $validTo = new \DateTimeImmutable('2100-01-01'); // announced long in advance

        $ecotone->sendCommandWithRoutingKey(
            OrganizationGateway::INVALIDATE_ORGANIZATION_NAME,
            new InvalidateOrganizationName($partyId, OrganizationNameUse::general, $validTo, new \DateTimeImmutable(self::FIXED_TIME)),
        );

        self::assertEquals(
            [new OrganizationNameInvalidated(partyId: $partyId, organizationName: $general->expire($validTo), invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME))],
            PrivateEvents::recordedBy($ecotone),
        );
        $current = $ecotone->getAggregate(Organization::class, $partyId)->getOrganizationName(new \DateTimeImmutable(self::FIXED_TIME));
        self::assertNotNull($current, 'the name is still valid after the operation date');
        self::assertEquals($validTo, $current->validity->validTo);
    }

    #[Test]
    public function should_end_organization_name_at_a_backdated_business_end(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $this->seedOrganization($ecotone, $partyId, [OrganizationName::of('Acme', OrganizationNameUse::general)]);

        $ecotone->sendCommandWithRoutingKey(
            OrganizationGateway::INVALIDATE_ORGANIZATION_NAME,
            new InvalidateOrganizationName($partyId, OrganizationNameUse::general, new \DateTimeImmutable('2020-01-01'), new \DateTimeImmutable(self::FIXED_TIME)),
        );

        self::assertNull($ecotone->getAggregate(Organization::class, $partyId)->getOrganizationName(new \DateTimeImmutable(self::FIXED_TIME)));
    }

    #[Test]
    public function should_emit_no_event_when_ending_a_name_again_at_its_end(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $this->seedOrganization($ecotone, $partyId, [OrganizationName::of('Acme', OrganizationNameUse::general)]);
        $validTo = new \DateTimeImmutable(self::FIXED_TIME);
        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::INVALIDATE_ORGANIZATION_NAME, new InvalidateOrganizationName($partyId, OrganizationNameUse::general, $validTo, $validTo));
        PrivateEvents::recordedBy($ecotone);

        $ecotone->sendCommandWithRoutingKey(OrganizationGateway::INVALIDATE_ORGANIZATION_NAME, new InvalidateOrganizationName($partyId, OrganizationNameUse::general, $validTo, $validTo));

        self::assertSame([], PrivateEvents::recordedBy($ecotone), 'the name is still valid at its end, which it already has');
    }

    #[Test]
    public function should_emit_no_event_when_business_end_is_before_name_validity_start(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $general = OrganizationName::of('Acme', OrganizationNameUse::general, Validity::from(new \DateTimeImmutable('2026-01-01')));
        $this->seedOrganization($ecotone, $partyId, [$general]);

        $ecotone->sendCommandWithRoutingKey(
            OrganizationGateway::INVALIDATE_ORGANIZATION_NAME,
            new InvalidateOrganizationName($partyId, OrganizationNameUse::general, new \DateTimeImmutable('2025-06-01'), new \DateTimeImmutable(self::FIXED_TIME)),
        );

        self::assertSame([], PrivateEvents::recordedBy($ecotone));
    }

    private function seedOrganization(
        FlowTestSupport $ecotone,
        PartyId $partyId,
        array $organizationNames,
        array $extraEvents = [],
    ): void {
        $ecotone->withEventsFor(
            identifiers: $partyId,
            aggregateClass: Organization::class,
            events: [
                new OrganizationRegistered(
                    partyId: $partyId,
                    organizationNames: $organizationNames,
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
            ->withClassesToResolve(PartyServices::modelClasses())
            ->withContainer([
                ...PartyServices::all(),
            ])
            ->withInMemoryEventSourcedRepository()
            ->build()
        ;
    }
}
