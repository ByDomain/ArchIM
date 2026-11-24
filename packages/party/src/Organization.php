<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party;

use ByDomain\ArchIM\Party\Event\OrganizationNameDefined;
use ByDomain\ArchIM\Party\Event\OrganizationNameInvalidated;
use ByDomain\ArchIM\Party\Event\OrganizationNameUpdated;
use ByDomain\ArchIM\Party\Event\OrganizationRegistered;
use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\Organization\OrganizationNameUse;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRole;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\DefineOrganizationName;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\InvalidateOrganizationName;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RegisterCompany;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveRole;
use ByDomain\ArchIM\Party\PublishedLanguage\OrganizationGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\Query\GetOrganizationName;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierDefiningPolicy\AlwaysAllowRegisteredIdentifierDefiningPolicy;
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
        $existing = $this->validNameByUse($command->organizationName->use);

        if ($existing === null) {
            return [new OrganizationNameDefined(
                partyId: $this->partyId,
                organizationName: $command->organizationName,
                definedAt: $command->definedAt,
            )];
        }

        if ($existing->equals($command->organizationName)) {
            return [];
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

        if ($existing !== null) {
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

    public function getOrganizationName(): ?OrganizationName
    {
        return $this->validNameByUse(OrganizationNameUse::general);
    }

    /** @return OrganizationName[] */
    public function getOtherOrganizationNames(): array
    {
        return array_values(
            array_filter(
                $this->organizationNames,
                static fn(OrganizationName $name): bool => $name->use !== OrganizationNameUse::general && $name->isValid(),
            ),
        );
    }

    private function validNameByUse(OrganizationNameUse $use, ?\DateTimeImmutable $validAt = null): ?OrganizationName
    {
        $name = $this->organizationNames[$use->value] ?? null;
        if ($name === null || !$name->isValid($validAt)) {
            return null;
        }

        return $name;
    }
}
