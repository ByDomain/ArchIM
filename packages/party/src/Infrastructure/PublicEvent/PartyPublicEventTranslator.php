<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\PublicEvent;

use ByDomain\ArchIM\Messaging\PublicEvent;
use ByDomain\ArchIM\Messaging\SourceEvent;
use ByDomain\ArchIM\Party\Address\AddressDetails;
use ByDomain\ArchIM\Party\Address\AddressType;
use ByDomain\ArchIM\Party\Address\AddressUseType;
use ByDomain\ArchIM\Party\Address\EmailAddressDetails;
use ByDomain\ArchIM\Party\Address\GeoAddressDetails;
use ByDomain\ArchIM\Party\Address\GLNAddressDetails;
use ByDomain\ArchIM\Party\Event;
use ByDomain\ArchIM\Party\Infrastructure\Converter\OperatingScopeConverter;
use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent as Public_;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ByDomain\ArchIM\Party\Roles\Role;
use ByDomain\ArchIM\Validity;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\EventBus;

/**
 * Translates Party's private event-sourcing events into its public events (docs/knowledge-base/engineering/public-events.md).
 *
 * Runs synchronously in the command transaction, so the public event reaches the outbox together with the event
 * store append. `id` and `version` are the recording aggregate's identifier and version: the party for the party,
 * addresses and capabilities streams, the relationship for the relationship stream.
 */
final class PartyPublicEventTranslator
{
    private const string PREFIX = 'party.public_event.';

    #[EventHandler(listenTo: Event\PersonRegistered::NAME, endpointId: self::PREFIX . 'person_registered')]
    public function personRegistered(Event\PersonRegistered $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\PersonRegistered(
            id: $source->aggregateId,
            version: $source->version,
            firstName: $event->personalData->firstName,
            lastName: $event->personalData->lastName,
            roles: self::roles($event->roles),
            registeredIdentifiers: self::registeredIdentifiers($event->registeredIdentifiers),
            registeredAt: $event->registeredAt,
        ));
    }

    #[EventHandler(listenTo: Event\OrganizationRegistered::NAME, endpointId: self::PREFIX . 'organization_registered')]
    public function organizationRegistered(Event\OrganizationRegistered $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\OrganizationRegistered(
            id: $source->aggregateId,
            version: $source->version,
            names: array_values(array_map(
                static fn(OrganizationName $name): array => [
                    'name' => $name->value,
                    'use' => $name->use->value,
                    'validFrom' => self::validFrom($name->validity),
                    'validTo' => self::validTo($name->validity),
                ],
                $event->organizationNames,
            )),
            roles: self::roles($event->roles),
            registeredIdentifiers: self::registeredIdentifiers($event->registeredIdentifiers),
            registeredAt: $event->registeredAt,
        ));
    }

    #[EventHandler(listenTo: Event\PersonalDataUpdated::NAME, endpointId: self::PREFIX . 'personal_data_updated')]
    public function personalDataUpdated(Event\PersonalDataUpdated $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\PersonalDataUpdated(
            id: $source->aggregateId,
            version: $source->version,
            firstName: $event->personalData->firstName,
            lastName: $event->personalData->lastName,
            updatedAt: $event->updatedAt,
        ));
    }

    #[EventHandler(listenTo: Event\PersonalDataErased::NAME, endpointId: self::PREFIX . 'personal_data_erased')]
    public function personalDataErased(Event\PersonalDataErased $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\PersonalDataErased(
            id: $source->aggregateId,
            version: $source->version,
            erasedAt: $event->erasedAt,
        ));
    }

    #[EventHandler(listenTo: Event\OrganizationNameDefined::NAME, endpointId: self::PREFIX . 'organization_name_defined')]
    public function organizationNameDefined(Event\OrganizationNameDefined $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publishNameChange($eventBus, $metadata, $event->organizationName, $event->definedAt);
    }

    #[EventHandler(listenTo: Event\OrganizationNameUpdated::NAME, endpointId: self::PREFIX . 'organization_name_updated')]
    public function organizationNameUpdated(Event\OrganizationNameUpdated $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publishNameChange($eventBus, $metadata, $event->organizationName, $event->updatedAt);
    }

    #[EventHandler(listenTo: Event\OrganizationNameInvalidated::NAME, endpointId: self::PREFIX . 'organization_name_invalidated')]
    public function organizationNameInvalidated(Event\OrganizationNameInvalidated $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publishNameChange($eventBus, $metadata, $event->organizationName, $event->invalidatedAt);
    }

    #[EventHandler(listenTo: Event\RoleAdded::NAME, endpointId: self::PREFIX . 'role_added')]
    public function roleAdded(Event\RoleAdded $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\RoleAdded(
            id: $source->aggregateId,
            version: $source->version,
            role: (string) $event->role,
            addedAt: $event->addedAt,
        ));
    }

    #[EventHandler(listenTo: Event\RoleRemoved::NAME, endpointId: self::PREFIX . 'role_removed')]
    public function roleRemoved(Event\RoleRemoved $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\RoleRemoved(
            id: $source->aggregateId,
            version: $source->version,
            role: (string) $event->role,
            removedAt: $event->removedAt,
        ));
    }

    #[EventHandler(listenTo: Event\RegisteredIdentifierAdded::NAME, endpointId: self::PREFIX . 'registered_identifier_added')]
    public function registeredIdentifierAdded(Event\RegisteredIdentifierAdded $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $identifier = $event->registeredIdentifier;
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\RegisteredIdentifierAdded(
            id: $source->aggregateId,
            version: $source->version,
            type: $identifier->type()->value,
            value: (string) $identifier,
            validFrom: self::validFrom($identifier->validity()),
            validTo: self::validTo($identifier->validity()),
            addedAt: $event->addedAt,
        ));
    }

    #[EventHandler(listenTo: Event\RegisteredIdentifierRemoved::NAME, endpointId: self::PREFIX . 'registered_identifier_removed')]
    public function registeredIdentifierRemoved(Event\RegisteredIdentifierRemoved $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\RegisteredIdentifierRemoved(
            id: $source->aggregateId,
            version: $source->version,
            type: $event->registeredIdentifier->type()->value,
            value: (string) $event->registeredIdentifier,
            removedAt: $event->removedAt,
        ));
    }

    #[EventHandler(listenTo: Event\PartyRelationshipAdded::NAME, endpointId: self::PREFIX . 'relationship_added')]
    public function relationshipAdded(Event\PartyRelationshipAdded $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\RelationshipAdded(
            id: $source->aggregateId,
            version: $source->version,
            name: $event->name->value,
            fromPartyId: (string) $event->from->partyId,
            fromRole: (string) $event->from->role,
            toPartyId: (string) $event->to->partyId,
            toRole: (string) $event->to->role,
            validFrom: self::validFrom($event->validity),
            validTo: self::validTo($event->validity),
            addedAt: $event->addedAt,
        ));
    }

    #[EventHandler(listenTo: Event\PartyRelationshipInvalidated::NAME, endpointId: self::PREFIX . 'relationship_invalidated')]
    public function relationshipInvalidated(Event\PartyRelationshipInvalidated $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\RelationshipInvalidated(
            id: $source->aggregateId,
            version: $source->version,
            name: $event->name->value,
            fromPartyId: (string) $event->from->partyId,
            fromRole: (string) $event->from->role,
            toPartyId: (string) $event->to->partyId,
            toRole: (string) $event->to->role,
            validTo: $event->validTo,
            invalidatedAt: $event->invalidatedAt,
        ));
    }

    #[EventHandler(listenTo: Event\EmailAddressDefined::NAME, endpointId: self::PREFIX . 'email_address_defined')]
    public function emailAddressDefined(Event\EmailAddressDefined $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publishAddressDefined($eventBus, $metadata, $event, AddressType::EMAIL, $event->details, $event->useTypes, $event->validity, $event->definedAt);
    }

    #[EventHandler(listenTo: Event\GeoAddressDefined::NAME, endpointId: self::PREFIX . 'geo_address_defined')]
    public function geoAddressDefined(Event\GeoAddressDefined $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publishAddressDefined($eventBus, $metadata, $event, AddressType::GEO, $event->details, $event->useTypes, $event->validity, $event->definedAt);
    }

    #[EventHandler(listenTo: Event\GLNAddressDefined::NAME, endpointId: self::PREFIX . 'gln_address_defined')]
    public function glnAddressDefined(Event\GLNAddressDefined $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publishAddressDefined($eventBus, $metadata, $event, AddressType::GLN, $event->details, $event->useTypes, $event->validity, $event->definedAt);
    }

    #[EventHandler(listenTo: Event\EmailAddressUpdated::NAME, endpointId: self::PREFIX . 'email_address_updated')]
    public function emailAddressUpdated(Event\EmailAddressUpdated $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publishAddressUpdated($eventBus, $metadata, $event, AddressType::EMAIL, $event->details, $event->useTypes, $event->validity, $event->updatedAt);
    }

    #[EventHandler(listenTo: Event\GeoAddressUpdated::NAME, endpointId: self::PREFIX . 'geo_address_updated')]
    public function geoAddressUpdated(Event\GeoAddressUpdated $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publishAddressUpdated($eventBus, $metadata, $event, AddressType::GEO, $event->details, $event->useTypes, $event->validity, $event->updatedAt);
    }

    #[EventHandler(listenTo: Event\GLNAddressUpdated::NAME, endpointId: self::PREFIX . 'gln_address_updated')]
    public function glnAddressUpdated(Event\GLNAddressUpdated $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publishAddressUpdated($eventBus, $metadata, $event, AddressType::GLN, $event->details, $event->useTypes, $event->validity, $event->updatedAt);
    }

    #[EventHandler(listenTo: Event\EmailAddressRemoved::NAME, endpointId: self::PREFIX . 'email_address_removed')]
    public function emailAddressRemoved(Event\EmailAddressRemoved $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publishAddressRemoved($eventBus, $metadata, $event, AddressType::EMAIL, $event->removedAt);
    }

    #[EventHandler(listenTo: Event\GeoAddressRemoved::NAME, endpointId: self::PREFIX . 'geo_address_removed')]
    public function geoAddressRemoved(Event\GeoAddressRemoved $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publishAddressRemoved($eventBus, $metadata, $event, AddressType::GEO, $event->removedAt);
    }

    #[EventHandler(listenTo: Event\GLNAddressRemoved::NAME, endpointId: self::PREFIX . 'gln_address_removed')]
    public function glnAddressRemoved(Event\GLNAddressRemoved $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publishAddressRemoved($eventBus, $metadata, $event, AddressType::GLN, $event->removedAt);
    }

    #[EventHandler(listenTo: Event\CapabilityAdded::NAME, endpointId: self::PREFIX . 'capability_added')]
    public function capabilityAdded(Event\CapabilityAdded $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $capability = $event->capability;
        $scopeConverter = new OperatingScopeConverter();
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\CapabilityAdded(
            id: $source->aggregateId,
            version: $source->version,
            partyId: (string) $event->partyId,
            capabilityId: (string) $capability->id,
            type: $capability->type->name,
            scopes: array_values(array_map($scopeConverter->convertFrom(...), $capability->scopes)),
            validFrom: self::validFrom($capability->validity),
            validTo: self::validTo($capability->validity),
            addedAt: $event->addedAt,
        ));
    }

    #[EventHandler(listenTo: Event\CapabilityInvalidated::NAME, endpointId: self::PREFIX . 'capability_invalidated')]
    public function capabilityInvalidated(Event\CapabilityInvalidated $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\CapabilityInvalidated(
            id: $source->aggregateId,
            version: $source->version,
            partyId: (string) $event->partyId,
            capabilityId: (string) $event->capabilityId,
            validTo: $event->validTo,
            invalidatedAt: $event->invalidatedAt,
        ));
    }

    /**
     * @param array<string, mixed> $metadata
     * @param \Closure(SourceEvent): PublicEvent $publicEvent
     */
    private function publish(EventBus $eventBus, array $metadata, \Closure $publicEvent): void
    {
        $source = SourceEvent::fromMetadata($metadata);

        $eventBus->publish($publicEvent($source), metadata: $source->publicMetadata());
    }

    /** @param array<string, mixed> $metadata */
    private function publishNameChange(EventBus $eventBus, array $metadata, OrganizationName $name, \DateTimeImmutable $changedAt): void
    {
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\OrganizationNameChanged(
            id: $source->aggregateId,
            version: $source->version,
            use: $name->use->value,
            name: $name->value,
            validFrom: self::validFrom($name->validity),
            validTo: self::validTo($name->validity),
            changedAt: $changedAt,
        ));
    }

    /**
     * @param array<string, mixed> $metadata
     * @param AddressUseType[] $useTypes
     */
    private function publishAddressDefined(EventBus $eventBus, array $metadata, Event\AddressDefinedEvent $event, AddressType $type, AddressDetails $details, array $useTypes, Validity $validity, \DateTimeImmutable $definedAt): void
    {
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\AddressDefined(
            id: $source->aggregateId,
            version: $source->version,
            partyId: (string) $event->partyId(),
            addressId: (string) $event->addressId(),
            type: $type->value,
            useTypes: self::useTypes($useTypes),
            details: self::details($details),
            validFrom: self::validFrom($validity),
            validTo: self::validTo($validity),
            definedAt: $definedAt,
        ));
    }

    /**
     * @param array<string, mixed> $metadata
     * @param AddressUseType[] $useTypes
     */
    private function publishAddressUpdated(EventBus $eventBus, array $metadata, Event\AddressUpdatedEvent $event, AddressType $type, AddressDetails $details, array $useTypes, Validity $validity, \DateTimeImmutable $updatedAt): void
    {
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\AddressUpdated(
            id: $source->aggregateId,
            version: $source->version,
            partyId: (string) $event->partyId(),
            addressId: (string) $event->addressId(),
            type: $type->value,
            useTypes: self::useTypes($useTypes),
            details: self::details($details),
            validFrom: self::validFrom($validity),
            validTo: self::validTo($validity),
            updatedAt: $updatedAt,
        ));
    }

    /** @param array<string, mixed> $metadata */
    private function publishAddressRemoved(EventBus $eventBus, array $metadata, Event\AddressRemovedEvent $event, AddressType $type, \DateTimeImmutable $removedAt): void
    {
        $this->publish($eventBus, $metadata, static fn(SourceEvent $source) => new Public_\AddressRemoved(
            id: $source->aggregateId,
            version: $source->version,
            partyId: (string) $event->partyId(),
            addressId: (string) $event->addressId(),
            type: $type->value,
            removedAt: $removedAt,
        ));
    }

    /**
     * @param Role[] $roles
     *
     * @return list<string>
     */
    private static function roles(array $roles): array
    {
        return array_values(array_map(static fn(Role $role): string => (string) $role, $roles));
    }

    /**
     * @param RegisteredIdentifier[] $identifiers
     *
     * @return list<array{type: string, value: string, validFrom: ?\DateTimeImmutable, validTo: ?\DateTimeImmutable}>
     */
    private static function registeredIdentifiers(array $identifiers): array
    {
        return array_values(array_map(
            static fn(RegisteredIdentifier $identifier): array => [
                'type' => $identifier->type()->value,
                'value' => (string) $identifier,
                'validFrom' => self::validFrom($identifier->validity()),
                'validTo' => self::validTo($identifier->validity()),
            ],
            $identifiers,
        ));
    }

    /**
     * @param AddressUseType[] $useTypes
     *
     * @return list<string>
     */
    private static function useTypes(array $useTypes): array
    {
        return array_values(array_map(static fn(AddressUseType $useType): string => $useType->value, $useTypes));
    }

    /** @return array<string, string> */
    private static function details(AddressDetails $details): array
    {
        return match (true) {
            $details instanceof EmailAddressDetails => ['email' => $details->email],
            $details instanceof GeoAddressDetails => [
                'name' => $details->name,
                'street' => $details->street,
                'building' => $details->building,
                'flat' => $details->flat,
                'city' => $details->city,
                'zip' => (string) $details->zip,
                'country' => $details->country,
            ],
            $details instanceof GLNAddressDetails => ['gln' => (string) $details->gln],
            default => throw new \InvalidArgumentException('Unknown address details: ' . $details::class),
        };
    }

    /** An open start (`Validity::always()`, `Validity::until()`) is published as null. */
    private static function validFrom(Validity $validity): ?\DateTimeImmutable
    {
        return $validity->validFrom == Validity::always()->validFrom ? null : $validity->validFrom;
    }

    /** An open end (`Validity::always()`, `Validity::from()`) is published as null. */
    private static function validTo(Validity $validity): ?\DateTimeImmutable
    {
        return $validity->validTo == Validity::always()->validTo ? null : $validity->validTo;
    }
}
