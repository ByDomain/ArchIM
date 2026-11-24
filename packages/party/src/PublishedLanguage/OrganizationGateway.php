<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage;

use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddRole;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\DefineOrganizationName;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\InvalidateOrganizationName;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RegisterCompany;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveRegisteredIdentifier;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveRole;
use ByDomain\ArchIM\Party\PublishedLanguage\Query\GetOrganizationName;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Munus\Control\Option;

/**
 * A gateway call does not go through the command bus, so `withTransactionOnCommandBus` does not cover it:
 * `#[DbalTransaction]` makes the change and its outbox rows one transaction.
 */
#[DbalTransaction]
interface OrganizationGateway
{
    final public const string REGISTER_ORGANIZATION = 'party.organization.register-organization';
    final public const string SET_ORGANIZATION_NAME = 'party.organization.set-organization-name';
    final public const string INVALIDATE_ORGANIZATION_NAME = 'organization.remove-organization-name-by-use';
    final public const string GET_ORGANIZATION_NAME = 'party.organization.get-organization-name-by-use';
    final public const string ADD_REGISTERED_IDENTIFIER = 'party.organization.add-registered-identifier';
    final public const string REMOVE_REGISTERED_IDENTIFIER = 'party.organization.remove-registered-identifier';
    final public const string ADD_ROLE = 'party.organization.add-role';
    final public const string REMOVE_ROLE = 'party.organization.remove-role';

    #[BusinessMethod(self::REGISTER_ORGANIZATION)]
    public function registerCompany(#[Payload] RegisterCompany $command): void;

    #[BusinessMethod(self::SET_ORGANIZATION_NAME)]
    public function setOrganizationName(#[Payload] DefineOrganizationName $command): void;

    #[BusinessMethod(self::ADD_REGISTERED_IDENTIFIER)]
    public function addRegisteredIdentifier(#[Payload] AddRegisteredIdentifier $command): array;

    #[BusinessMethod(self::REMOVE_REGISTERED_IDENTIFIER)]
    public function removeRegisteredIdentifier(#[Payload] RemoveRegisteredIdentifier $command): array;

    #[BusinessMethod(self::ADD_ROLE)]
    public function addRole(#[Payload] AddRole $command): array;

    #[BusinessMethod(self::REMOVE_ROLE)]
    public function removeRole(#[Payload] RemoveRole $command): array;

    #[BusinessMethod(self::INVALIDATE_ORGANIZATION_NAME)]
    public function invalidateOrganizationName(#[Payload] InvalidateOrganizationName $command): array;

    /**
     * @return Option<OrganizationName>
     */
    #[BusinessMethod(self::GET_ORGANIZATION_NAME)]
    public function getOrganizationName(#[Payload] GetOrganizationName $query): Option;
}
