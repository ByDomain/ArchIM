<?php

declare(strict_types=1);

namespace ArchIM\Party;

use ArchIM\Party\Event\OrganizationNameDefined;
use ArchIM\Party\Event\OrganizationNameInvalidated;
use ArchIM\Party\Event\OrganizationNameUpdated;
use ArchIM\Party\Event\OrganizationRegistered;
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
use ArchIM\Party\PublishedLanguage\Query\GetOrganizationName;
use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierDefiningPolicy\AlwaysAllowRegisteredIdentifierDefiningPolicy;
use Ecotone\EventSourcing\Attribute\AggregateType;
use Ecotone\EventSourcing\Attribute\Stream;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventSourcingAggregate;
use Ecotone\Modelling\Attribute\EventSourcingHandler;
use Ecotone\Modelling\Attribute\QueryHandler;
use Munus\Control\Option;

#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class Organization extends Party
{
    /** @var array<string, OrganizationName> keyed by OrganizationNameUse->value */
    protected array $organizationNames;

    public function __construct() {}

    #[CommandHandler(routingKey: OrganizationGateway::REGISTER_ORGANIZATION)]
    public static function registerCompany(#[Payload] RegisterCompany $command): array
    {
        [$roles, $registeredIdentifiers] = self::registration($command->roles, $command->registeredIdentifiers, new AlwaysAllowRegisteredIdentifierDefiningPolicy());

        return [new OrganizationRegistered(
            partyId: $command->partyId,
            organizationNames: $command->organizationNames,
            roles: $roles,
            registeredIdentifiers: $registeredIdentifiers,
            registeredAt: $command->registeredAt,
        )];
    }

    #[CommandHandler(routingKey: OrganizationGateway::SET_ORGANIZATION_NAME)]
    public function setOrganizationName(#[Payload] DefineOrganizationName $command): array
    {
        $held = $this->organizationNames[$command->organizationName->use->value] ?? null;
        if ($held !== null && $held->equals($command->organizationName)) {
            return [];
        }

        // replacing a name valid when the command is carried out updates it; otherwise the use gets a name again
        $existing = $this->validNameByUse($command->organizationName->use, $command->definedAt);

        if ($existing === null) {
            return [new OrganizationNameDefined(
                partyId: $this->partyId,
                organizationName: $command->organizationName,
                definedAt: $command->definedAt,
            )];
        }

        return [new OrganizationNameUpdated(
            partyId: $this->partyId,
            organizationName: $command->organizationName,
            updatedAt: $command->definedAt,
        )];
    }

    #[CommandHandler(routingKey: OrganizationGateway::INVALIDATE_ORGANIZATION_NAME)]
    public function invalidateOrganizationName(#[Payload] InvalidateOrganizationName $command): array
    {
        $existing = $this->validNameByUse($command->use, $command->validTo);

        // an end is inclusive, so a name ended at validTo is still valid at it: ending it there again changes nothing
        if ($existing !== null && $command->validTo < $existing->validity->validTo) {
            return [new OrganizationNameInvalidated(
                partyId: $this->partyId,
                organizationName: $existing->expire($command->validTo),
                invalidatedAt: $command->invalidatedAt,
            )];
        }

        return [];
    }

    #[CommandHandler(routingKey: OrganizationGateway::ADD_REGISTERED_IDENTIFIER)]
    public function handleAddingRegisteredIdentifier(#[Payload] AddRegisteredIdentifier $command): array
    {
        return $this->addRegisteredIdentifier($command, new AlwaysAllowRegisteredIdentifierDefiningPolicy());
    }

    #[CommandHandler(routingKey: OrganizationGateway::REMOVE_REGISTERED_IDENTIFIER)]
    public function removeRegisteredIdentifier(#[Payload] RemoveRegisteredIdentifier $command): array
    {
        return parent::removeRegisteredIdentifier($command);
    }

    #[CommandHandler(routingKey: OrganizationGateway::ADD_ROLE)]
    public function addRole(#[Payload] AddRole $command): array
    {
        return parent::addRole($command);
    }

    #[CommandHandler(routingKey: OrganizationGateway::REMOVE_ROLE)]
    public function removeRole(#[Payload] RemoveRole $command): array
    {
        return parent::removeRole($command);
    }

    #[QueryHandler(routingKey: OrganizationGateway::GET_ORGANIZATION_NAME)]
    public function getOrganizationNameByUse(#[Payload] GetOrganizationName $query): Option
    {
        return Option::of($this->validNameByUse($query->use, $query->validAt));
    }

    #[EventSourcingHandler]
    public function applyOrganizationRegistered(OrganizationRegistered $event): void
    {
        $this->applyRegistration($event->partyId, $event->roles, $event->registeredIdentifiers);
        $this->organizationNames = [];
        foreach ($event->organizationNames as $name) {
            $this->organizationNames[$name->use->value] = $name;
        }
    }

    #[EventSourcingHandler]
    public function applyOrganizationNameAdded(OrganizationNameDefined $event): void
    {
        $this->organizationNames[$event->organizationName->use->value] = $event->organizationName;
    }

    #[EventSourcingHandler]
    public function applyOrganizationNameUpdated(OrganizationNameUpdated $event): void
    {
        $this->organizationNames[$event->organizationName->use->value] = $event->organizationName;
    }

    #[EventSourcingHandler]
    public function applyOrganizationNameInvalidated(OrganizationNameInvalidated $event): void
    {
        // the event carries the name expired at its business end (validTo); it stays valid until then
        $this->organizationNames[$event->organizationName->use->value] = $event->organizationName;
    }

    public function getOrganizationName(\DateTimeImmutable $at): ?OrganizationName
    {
        return $this->validNameByUse(OrganizationNameUse::general, $at);
    }

    /** @return OrganizationName[] */
    public function getOtherOrganizationNames(\DateTimeImmutable $at): array
    {
        return array_values(
            array_filter(
                $this->organizationNames,
                static fn(OrganizationName $name): bool => $name->use !== OrganizationNameUse::general && $name->isValidAt($at),
            ),
        );
    }

    private function validNameByUse(OrganizationNameUse $use, \DateTimeImmutable $validAt): ?OrganizationName
    {
        $name = $this->organizationNames[$use->value] ?? null;
        if ($name === null || !$name->isValidAt($validAt)) {
            return null;
        }

        return $name;
    }
}
