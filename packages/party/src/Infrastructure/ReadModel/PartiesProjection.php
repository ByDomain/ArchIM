<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\ReadModel;

use ByDomain\ArchIM\Party\Event\OrganizationNameDefined;
use ByDomain\ArchIM\Party\Event\OrganizationNameInvalidated;
use ByDomain\ArchIM\Party\Event\OrganizationNameUpdated;
use ByDomain\ArchIM\Party\Event\OrganizationRegistered;
use ByDomain\ArchIM\Party\Event\PersonalDataErased;
use ByDomain\ArchIM\Party\Event\PersonalDataUpdated;
use ByDomain\ArchIM\Party\Event\PersonRegistered;
use ByDomain\ArchIM\Party\Event\RegisteredIdentifierAdded;
use ByDomain\ArchIM\Party\Event\RegisteredIdentifierRemoved;
use ByDomain\ArchIM\Party\Event\RoleAdded;
use ByDomain\ArchIM\Party\Event\RoleRemoved;
use ByDomain\ArchIM\Party\Infrastructure\Converter\StoredValues;
use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\Party;
use ByDomain\ArchIM\Party\Person\PersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\ReadModel\PartyKind;
use ByDomain\ArchIM\Party\ReadModel\PartyName;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ByDomain\ArchIM\Party\Roles\Role;
use ByDomain\ArchIM\Validity;
use Doctrine\DBAL\Connection;
use Ecotone\EventSourcing\Attribute\FromStream;
use Ecotone\EventSourcing\Attribute\ProjectionDelete;
use Ecotone\EventSourcing\Attribute\ProjectionInitialization;
use Ecotone\EventSourcing\Attribute\ProjectionReset;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Projecting\Attribute\ProjectionV2;
use Interop\Queue\ConnectionFactory;

/**
 * Parties as they are now, from the `party` stream (persons and organizations): one row per party, its names with their
 * validity (searched by name) and its registered identifiers (searched by identifier). Synchronous: kept in the
 * command's transaction.
 */
#[ProjectionV2(self::NAME)]
#[FromStream(Party::STREAM, Party::AGGREGATE_TYPE)]
final readonly class PartiesProjection
{
    public const string NAME = 'party_parties';
    public const string PARTIES = 'party_parties';
    public const string NAMES = 'party_names';
    public const string IDENTIFIERS = 'party_registered_identifiers';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    #[ProjectionInitialization]
    public function initialize(): void
    {
        foreach (self::schemaSql() as $statement) {
            $this->connection()->executeStatement($statement);
        }
    }

    #[ProjectionReset]
    public function reset(): void
    {
        foreach ([self::IDENTIFIERS, self::NAMES, self::PARTIES] as $table) {
            $this->connection()->executeStatement('DELETE FROM ' . $table);
        }
    }

    #[ProjectionDelete]
    public function delete(): void
    {
        foreach ([self::IDENTIFIERS, self::NAMES, self::PARTIES] as $table) {
            $this->connection()->executeStatement('DROP TABLE IF EXISTS ' . $table);
        }
    }

    #[EventHandler]
    public function whenPersonRegistered(PersonRegistered $event): void
    {
        $this->register($event->partyId, PartyKind::PERSON, $event->roles, $event->registeredAt, $event->personalData);
        $this->personName($event->partyId, $event->personalData);
        $this->identifiers($event->partyId, $event->registeredIdentifiers);
    }

    #[EventHandler]
    public function whenOrganizationRegistered(OrganizationRegistered $event): void
    {
        $this->register($event->partyId, PartyKind::ORGANIZATION, $event->roles, $event->registeredAt);
        foreach ($event->organizationNames as $name) {
            $this->organizationName($event->partyId, $name);
        }
        $this->identifiers($event->partyId, $event->registeredIdentifiers);
    }

    #[EventHandler]
    public function whenPersonalDataUpdated(PersonalDataUpdated $event): void
    {
        $this->connection()->update(self::PARTIES, ['first_name' => $event->personalData->firstName, 'last_name' => $event->personalData->lastName], ['party_id' => (string) $event->partyId]);
        $this->personName($event->partyId, $event->personalData);
    }

    #[EventHandler]
    public function whenOrganizationNameDefined(OrganizationNameDefined $event): void
    {
        $this->organizationName($event->partyId, $event->organizationName);
    }

    #[EventHandler]
    public function whenOrganizationNameUpdated(OrganizationNameUpdated $event): void
    {
        $this->organizationName($event->partyId, $event->organizationName);
    }

    #[EventHandler]
    public function whenOrganizationNameInvalidated(OrganizationNameInvalidated $event): void
    {
        $this->organizationName($event->partyId, $event->organizationName);
    }

    #[EventHandler]
    public function whenRoleAdded(RoleAdded $event): void
    {
        $this->connection()->executeStatement(
            'UPDATE ' . self::PARTIES . ' SET roles = roles || to_jsonb(CAST(:role AS TEXT))
              WHERE party_id = :partyId AND NOT jsonb_exists(roles, :role)',
            ['role' => (string) $event->role, 'partyId' => (string) $event->partyId],
        );
    }

    #[EventHandler]
    public function whenRoleRemoved(RoleRemoved $event): void
    {
        $this->connection()->executeStatement(
            'UPDATE ' . self::PARTIES . ' SET roles = roles - CAST(:role AS TEXT) WHERE party_id = :partyId',
            ['role' => (string) $event->role, 'partyId' => (string) $event->partyId],
        );
    }

    #[EventHandler]
    public function whenRegisteredIdentifierAdded(RegisteredIdentifierAdded $event): void
    {
        $this->identifiers($event->partyId, [$event->registeredIdentifier]);
    }

    #[EventHandler]
    public function whenRegisteredIdentifierRemoved(RegisteredIdentifierRemoved $event): void
    {
        $this->connection()->delete(self::IDENTIFIERS, [
            'party_id' => (string) $event->partyId,
            'type' => $event->registeredIdentifier->type()->value,
            'value' => (string) $event->registeredIdentifier,
        ]);
    }

    /** Nothing that identifies the person stays: names and identifiers go, the party row keeps kind, roles and date. */
    #[EventHandler]
    public function whenPersonalDataErased(PersonalDataErased $event): void
    {
        $partyId = (string) $event->partyId;
        $this->connection()->update(self::PARTIES, ['first_name' => null, 'last_name' => null], ['party_id' => $partyId]);
        $this->connection()->delete(self::NAMES, ['party_id' => $partyId]);
        $this->connection()->delete(self::IDENTIFIERS, ['party_id' => $partyId]);
    }

    /**
     * The tables and the indexes of the queries; idempotent. Also run by the module's migration: a command from another
     * deployment (`PartyCommandsReceiver`, ADR 0012) reads them before any party may have been projected.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::PARTIES . ' (
                party_id UUID PRIMARY KEY,
                kind TEXT NOT NULL,
                first_name TEXT,
                last_name TEXT,
                roles JSONB NOT NULL,
                registered_at TIMESTAMPTZ NOT NULL
            )',
            'CREATE TABLE IF NOT EXISTS ' . self::NAMES . ' (
                party_id UUID NOT NULL,
                use TEXT NOT NULL,
                name TEXT NOT NULL,
                valid_from TIMESTAMPTZ,
                valid_to TIMESTAMPTZ,
                PRIMARY KEY (party_id, use)
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::NAMES . '_lower_name ON ' . self::NAMES . ' (lower(name) text_pattern_ops)',
            'CREATE TABLE IF NOT EXISTS ' . self::IDENTIFIERS . ' (
                party_id UUID NOT NULL,
                type TEXT NOT NULL,
                value TEXT NOT NULL,
                valid_from TIMESTAMPTZ,
                valid_to TIMESTAMPTZ,
                PRIMARY KEY (party_id, type, value)
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::IDENTIFIERS . '_value ON ' . self::IDENTIFIERS . ' (value, type)',
        ];
    }

    /** @param Role[] $roles */
    private function register(PartyId $partyId, PartyKind $kind, array $roles, \DateTimeImmutable $registeredAt, ?PersonalData $personalData = null): void
    {
        $this->connection()->insert(self::PARTIES, [
            'party_id' => (string) $partyId,
            'kind' => $kind->value,
            'first_name' => $personalData?->firstName,
            'last_name' => $personalData?->lastName,
            'roles' => json_encode(StoredValues::roles($roles), \JSON_THROW_ON_ERROR),
            'registered_at' => StoredValues::date($registeredAt),
        ]);
    }

    private function personName(PartyId $partyId, PersonalData $personalData): void
    {
        $this->name($partyId, PartyName::PERSON_USE, trim($personalData->firstName . ' ' . $personalData->lastName), Validity::always());
    }

    private function organizationName(PartyId $partyId, OrganizationName $name): void
    {
        $this->name($partyId, $name->use->value, $name->value, $name->validity);
    }

    private function name(PartyId $partyId, string $use, string $name, Validity $validity): void
    {
        $this->connection()->executeStatement(
            'INSERT INTO ' . self::NAMES . ' (party_id, use, name, valid_from, valid_to) VALUES (:partyId, :use, :name, :validFrom, :validTo)
             ON CONFLICT (party_id, use) DO UPDATE SET name = EXCLUDED.name, valid_from = EXCLUDED.valid_from, valid_to = EXCLUDED.valid_to',
            ['partyId' => (string) $partyId, 'use' => $use, 'name' => $name, ...self::validity($validity)],
        );
    }

    /** @param RegisteredIdentifier[] $identifiers */
    private function identifiers(PartyId $partyId, array $identifiers): void
    {
        foreach ($identifiers as $identifier) {
            $this->connection()->executeStatement(
                'INSERT INTO ' . self::IDENTIFIERS . ' (party_id, type, value, valid_from, valid_to) VALUES (:partyId, :type, :value, :validFrom, :validTo)
                 ON CONFLICT (party_id, type, value) DO UPDATE SET valid_from = EXCLUDED.valid_from, valid_to = EXCLUDED.valid_to',
                ['partyId' => (string) $partyId, 'type' => $identifier->type()->value, 'value' => (string) $identifier, ...self::validity($identifier->validity())],
            );
        }
    }

    /** @return array{validFrom: ?string, validTo: ?string} */
    private static function validity(Validity $validity): array
    {
        return StoredValues::validity($validity);
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
