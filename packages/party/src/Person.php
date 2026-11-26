<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party;

use ByDomain\ArchIM\Party\Event\PersonalDataErased;
use ByDomain\ArchIM\Party\Event\PersonalDataUpdated;
use ByDomain\ArchIM\Party\Event\PersonRegistered;
use ByDomain\ArchIM\Party\Person\PersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRole;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\ErasePersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RegisterPerson;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveRole;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\UpdatePersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\PersonGateway;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierDefiningPolicy\AlwaysAllowRegisteredIdentifierDefiningPolicy;
use Ecotone\EventSourcing\Attribute\AggregateType;
use Ecotone\EventSourcing\Attribute\Stream;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventSourcingAggregate;
use Ecotone\Modelling\Attribute\EventSourcingHandler;

#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class Person extends Party
{
    private PersonalData $personalData;

    public function __construct() {}

    #[CommandHandler(routingKey: PersonGateway::REGISTER_PERSON)]
    public static function registerPerson(RegisterPerson $command): array
    {
        [$roles, $registeredIdentifiers] = self::registration($command->roles, $command->registeredIdentifiers, new AlwaysAllowRegisteredIdentifierDefiningPolicy());

        return [new PersonRegistered(
            partyId: $command->partyId,
            personalData: $command->personalData,
            roles: $roles,
            registeredIdentifiers: $registeredIdentifiers,
            registeredAt: $command->registeredAt,
        )];
    }

    #[CommandHandler(routingKey: PersonGateway::UPDATE_PERSONAL_DATA)]
    public function updatePersonalData(UpdatePersonalData $command): array
    {
        if (!$this->personalData->equals($command->personalData)) {
            return [new PersonalDataUpdated(
                partyId: $this->partyId,
                personalData: $command->personalData,
                updatedAt: $command->updatedAt,
            )];
        }

        return [];
    }

    #[CommandHandler(routingKey: PersonGateway::ADD_REGISTERED_IDENTIFIER)]
    public function handleAddingRegisteredIdentifier(AddRegisteredIdentifier $command): array
    {
        return $this->addRegisteredIdentifier($command, new AlwaysAllowRegisteredIdentifierDefiningPolicy());
    }

    #[CommandHandler(routingKey: PersonGateway::REMOVE_REGISTERED_IDENTIFIER)]
    public function removeRegisteredIdentifier(RemoveRegisteredIdentifier $command): array
    {
        return parent::removeRegisteredIdentifier($command);
    }

    #[CommandHandler(routingKey: PersonGateway::ADD_ROLE)]
    public function addRole(AddRole $command): array
    {
        return parent::addRole($command);
    }

    #[CommandHandler(routingKey: PersonGateway::REMOVE_ROLE)]
    public function removeRole(RemoveRole $command): array
    {
        return parent::removeRole($command);
    }

    /**
     * Always recorded, even when nothing is left to erase: a repeated request forgets the key again. Rejected for an
     * organization, whose events share the `party` stream but never register a person.
     */
    #[CommandHandler(routingKey: PersonGateway::ERASE_PERSONAL_DATA)]
    public function erasePersonalData(ErasePersonalData $command): array
    {
        if (!isset($this->partyId)) {
            throw new \DomainException(\sprintf('Party %s is not a person.', $command->partyId));
        }

        return [new PersonalDataErased($this->partyId, $command->erasedAt)];
    }

    #[EventSourcingHandler]
    public function applyPersonRegistered(PersonRegistered $event): void
    {
        $this->applyRegistration($event->partyId, $event->roles, $event->registeredIdentifiers);
        $this->personalData = $event->personalData;
    }

    #[EventSourcingHandler]
    public function applyPersonalDataUpdated(PersonalDataUpdated $event): void
    {
        $this->personalData = $event->personalData;
    }

    #[EventSourcingHandler]
    public function applyPersonalDataErased(PersonalDataErased $event): void
    {
        $this->personalData = PersonalData::empty();
        $this->registeredIdentifiers = [];
    }

    public function personalData(): PersonalData
    {
        return $this->personalData;
    }
}
