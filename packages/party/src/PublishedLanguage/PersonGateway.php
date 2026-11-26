<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage;

use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRole;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\ErasePersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RegisterPerson;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveRole;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\UpdatePersonalData;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * A gateway call does not go through the command bus, so `withTransactionOnCommandBus` does not cover it:
 * `#[DbalTransaction]` makes the change and its outbox rows one transaction.
 */
#[DbalTransaction]
interface PersonGateway
{
    final public const string REGISTER_PERSON = 'party.person.register-person';
    final public const string UPDATE_PERSONAL_DATA = 'party.person.update-personal-data';
    final public const string ADD_REGISTERED_IDENTIFIER = 'party.person.add-registered-identifier';
    final public const string REMOVE_REGISTERED_IDENTIFIER = 'party.person.remove-registered-identifier';
    final public const string ADD_ROLE = 'party.person.add-role';
    final public const string REMOVE_ROLE = 'party.person.remove-role';
    final public const string ERASE_PERSONAL_DATA = 'party.person.erase-personal-data';

    #[BusinessMethod(self::REGISTER_PERSON)]
    public function register(#[Payload] RegisterPerson $command): void;

    #[BusinessMethod(self::UPDATE_PERSONAL_DATA)]
    public function updatePersonalData(#[Payload] UpdatePersonalData $command): void;

    #[BusinessMethod(self::ADD_REGISTERED_IDENTIFIER)]
    public function addRegisteredIdentifier(#[Payload] AddRegisteredIdentifier $command): array;

    #[BusinessMethod(self::REMOVE_REGISTERED_IDENTIFIER)]
    public function removeRegisteredIdentifier(#[Payload] RemoveRegisteredIdentifier $command): array;

    #[BusinessMethod(self::ADD_ROLE)]
    public function addRole(#[Payload] AddRole $command): array;

    #[BusinessMethod(self::REMOVE_ROLE)]
    public function removeRole(#[Payload] RemoveRole $command): array;

    /** Right to erasure: the person's name, registered identifiers and addresses are erased for good. */
    #[BusinessMethod(self::ERASE_PERSONAL_DATA)]
    public function erasePersonalData(#[Payload] ErasePersonalData $command): void;
}
