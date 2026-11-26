<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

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
use ByDomain\ArchIM\Party\Infrastructure\PersonalData\PersonalDataKeys;
use ByDomain\ArchIM\Party\Infrastructure\PersonalData\PersonalDataSeal;
use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\Person\PersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ByDomain\ArchIM\Party\Roles\Role;
use Ecotone\Messaging\Attribute\Converter;

/**
 * Hand-written converters of the events of the `party` stream (`Person`, `Organization`) for the event store. The
 * stored shape is described by `StoredValues`; changing it needs an upcaster for the events already stored. A person's
 * personal data and the registered identifiers of every party are sealed with the party's key (`PersonalDataSeal`);
 * once the key is forgotten they read as erased: empty names, identifiers of the same type with the value `erased`.
 */
final readonly class PartyEventConverters
{
    private const string ERASED = 'erased';

    private PersonalDataSeal $seal;

    public function __construct(PersonalDataKeys $keys)
    {
        $this->seal = new PersonalDataSeal($keys);
    }

    #[Converter]
    public function fromPersonRegistered(PersonRegistered $event): array
    {
        return [
            'partyId' => (string) $event->partyId,
            'personalData' => $this->seal->seal($event->partyId, self::personalData($event->personalData)),
            'roles' => StoredValues::roles($event->roles),
            'registeredIdentifiers' => $this->identifiers($event->partyId, $event->registeredIdentifiers),
            'registeredAt' => StoredValues::date($event->registeredAt),
        ];
    }

    #[Converter]
    public function toPersonRegistered(array $event): PersonRegistered
    {
        $partyId = PartyId::ofString($event['partyId']);

        return new PersonRegistered(
            $partyId,
            $this->toPersonalData($partyId, $event['personalData']),
            StoredValues::toRoles($event['roles']),
            $this->toIdentifiers($partyId, $event['registeredIdentifiers']),
            StoredValues::toDate($event['registeredAt']),
        );
    }

    #[Converter]
    public function fromOrganizationRegistered(OrganizationRegistered $event): array
    {
        return [
            'partyId' => (string) $event->partyId,
            'organizationNames' => array_values(array_map(StoredValues::organizationName(...), $event->organizationNames)),
            'roles' => StoredValues::roles($event->roles),
            'registeredIdentifiers' => $this->identifiers($event->partyId, $event->registeredIdentifiers),
            'registeredAt' => StoredValues::date($event->registeredAt),
        ];
    }

    #[Converter]
    public function toOrganizationRegistered(array $event): OrganizationRegistered
    {
        $partyId = PartyId::ofString($event['partyId']);

        return new OrganizationRegistered(
            $partyId,
            array_map(StoredValues::toOrganizationName(...), $event['organizationNames']),
            StoredValues::toRoles($event['roles']),
            $this->toIdentifiers($partyId, $event['registeredIdentifiers']),
            StoredValues::toDate($event['registeredAt']),
        );
    }

    #[Converter]
    public function fromPersonalDataUpdated(PersonalDataUpdated $event): array
    {
        return [
            'partyId' => (string) $event->partyId,
            'personalData' => $this->seal->seal($event->partyId, self::personalData($event->personalData)),
            'updatedAt' => StoredValues::date($event->updatedAt),
        ];
    }

    #[Converter]
    public function toPersonalDataUpdated(array $event): PersonalDataUpdated
    {
        $partyId = PartyId::ofString($event['partyId']);

        return new PersonalDataUpdated($partyId, $this->toPersonalData($partyId, $event['personalData']), StoredValues::toDate($event['updatedAt']));
    }

    #[Converter]
    public function fromOrganizationNameDefined(OrganizationNameDefined $event): array
    {
        return self::nameChange($event->partyId, $event->organizationName, $event->definedAt);
    }

    #[Converter]
    public function toOrganizationNameDefined(array $event): OrganizationNameDefined
    {
        return new OrganizationNameDefined(PartyId::ofString($event['partyId']), StoredValues::toOrganizationName($event['organizationName']), StoredValues::toDate($event['at']));
    }

    #[Converter]
    public function fromOrganizationNameUpdated(OrganizationNameUpdated $event): array
    {
        return self::nameChange($event->partyId, $event->organizationName, $event->updatedAt);
    }

    #[Converter]
    public function toOrganizationNameUpdated(array $event): OrganizationNameUpdated
    {
        return new OrganizationNameUpdated(PartyId::ofString($event['partyId']), StoredValues::toOrganizationName($event['organizationName']), StoredValues::toDate($event['at']));
    }

    #[Converter]
    public function fromOrganizationNameInvalidated(OrganizationNameInvalidated $event): array
    {
        return self::nameChange($event->partyId, $event->organizationName, $event->invalidatedAt);
    }

    #[Converter]
    public function toOrganizationNameInvalidated(array $event): OrganizationNameInvalidated
    {
        return new OrganizationNameInvalidated(PartyId::ofString($event['partyId']), StoredValues::toOrganizationName($event['organizationName']), StoredValues::toDate($event['at']));
    }

    #[Converter]
    public function fromRoleAdded(RoleAdded $event): array
    {
        return ['partyId' => (string) $event->partyId, 'role' => (string) $event->role, 'at' => StoredValues::date($event->addedAt)];
    }

    #[Converter]
    public function toRoleAdded(array $event): RoleAdded
    {
        return new RoleAdded(PartyId::ofString($event['partyId']), Role::of($event['role']), StoredValues::toDate($event['at']));
    }

    #[Converter]
    public function fromRoleRemoved(RoleRemoved $event): array
    {
        return ['partyId' => (string) $event->partyId, 'role' => (string) $event->role, 'at' => StoredValues::date($event->removedAt)];
    }

    #[Converter]
    public function toRoleRemoved(array $event): RoleRemoved
    {
        return new RoleRemoved(PartyId::ofString($event['partyId']), Role::of($event['role']), StoredValues::toDate($event['at']));
    }

    #[Converter]
    public function fromRegisteredIdentifierAdded(RegisteredIdentifierAdded $event): array
    {
        return [
            'partyId' => (string) $event->partyId,
            'registeredIdentifier' => $this->identifier($event->partyId, $event->registeredIdentifier),
            'at' => StoredValues::date($event->addedAt),
        ];
    }

    #[Converter]
    public function toRegisteredIdentifierAdded(array $event): RegisteredIdentifierAdded
    {
        $partyId = PartyId::ofString($event['partyId']);

        return new RegisteredIdentifierAdded(
            $partyId,
            $this->toIdentifier($partyId, $event['registeredIdentifier']),
            StoredValues::toDate($event['at']),
        );
    }

    #[Converter]
    public function fromRegisteredIdentifierRemoved(RegisteredIdentifierRemoved $event): array
    {
        return [
            'partyId' => (string) $event->partyId,
            'registeredIdentifier' => $this->identifier($event->partyId, $event->registeredIdentifier),
            'at' => StoredValues::date($event->removedAt),
        ];
    }

    #[Converter]
    public function toRegisteredIdentifierRemoved(array $event): RegisteredIdentifierRemoved
    {
        $partyId = PartyId::ofString($event['partyId']);

        return new RegisteredIdentifierRemoved(
            $partyId,
            $this->toIdentifier($partyId, $event['registeredIdentifier']),
            StoredValues::toDate($event['at']),
        );
    }

    #[Converter]
    public function fromPersonalDataErased(PersonalDataErased $event): array
    {
        return ['partyId' => (string) $event->partyId, 'erasedAt' => StoredValues::date($event->erasedAt)];
    }

    #[Converter]
    public function toPersonalDataErased(array $event): PersonalDataErased
    {
        return new PersonalDataErased(PartyId::ofString($event['partyId']), StoredValues::toDate($event['erasedAt']));
    }

    /** @return array<string, mixed> the type stays readable; the value and validity are sealed */
    private function identifier(PartyId $partyId, RegisteredIdentifier $identifier): array
    {
        $stored = StoredValues::registeredIdentifier($identifier);

        return ['type' => $stored['type'], ...$this->seal->seal($partyId, ['value' => $stored['value'], 'validity' => $stored['validity']])];
    }

    /** @param array<string, mixed> $stored */
    private function toIdentifier(PartyId $partyId, array $stored): RegisteredIdentifier
    {
        $type = $stored['type'];
        unset($stored['type']);
        $opened = $this->seal->open($partyId, $stored) ?? ['value' => self::ERASED, 'validity' => ['validFrom' => null, 'validTo' => null]];

        return StoredValues::toRegisteredIdentifier(['type' => $type, ...$opened]);
    }

    /**
     * @param RegisteredIdentifier[] $identifiers
     *
     * @return list<array<string, mixed>>
     */
    private function identifiers(PartyId $partyId, array $identifiers): array
    {
        return array_values(array_map(fn(RegisteredIdentifier $identifier): array => $this->identifier($partyId, $identifier), $identifiers));
    }

    /**
     * @param list<array<string, mixed>> $stored
     *
     * @return list<RegisteredIdentifier>
     */
    private function toIdentifiers(PartyId $partyId, array $stored): array
    {
        return array_map(fn(array $identifier): RegisteredIdentifier => $this->toIdentifier($partyId, $identifier), $stored);
    }

    /** @param array<string, mixed> $stored */
    private function toPersonalData(PartyId $partyId, array $stored): PersonalData
    {
        $data = $this->seal->open($partyId, $stored);

        return $data === null ? PersonalData::empty() : new PersonalData($data['firstName'], $data['lastName']);
    }

    /** @return array{firstName: string, lastName: string} */
    private static function personalData(PersonalData $data): array
    {
        return ['firstName' => $data->firstName, 'lastName' => $data->lastName];
    }


    /** @return array<string, mixed> */
    private static function nameChange(PartyId $partyId, OrganizationName $name, \DateTimeImmutable $at): array
    {
        return ['partyId' => (string) $partyId, 'organizationName' => StoredValues::organizationName($name), 'at' => StoredValues::date($at)];
    }
}
