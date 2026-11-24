<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Party\Organization\OrganizationName;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ByDomain\ArchIM\Party\Roles\Role;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class RegisterCompany
{
    /**
     * @param OrganizationName[]     $organizationNames
     * @param Role[]                 $roles
     * @param RegisteredIdentifier[] $registeredIdentifiers
     */
    public function __construct(
        #[TargetIdentifier]
        public PartyId $partyId,
        public array $organizationNames,
        public \DateTimeImmutable $registeredAt,
        public array $roles = [],
        public array $registeredIdentifiers = [],
    ) {
        Assertion::allIsInstanceOf($organizationNames, OrganizationName::class, 'organizationNames elements should be instance of ' . OrganizationName::class);
        Assertion::allIsInstanceOf($roles, Role::class, 'roles elements should be instance of ' . Role::class);
        Assertion::allIsInstanceOf($registeredIdentifiers, RegisteredIdentifier::class, 'registeredIdentifiers elements should be instance of ' . RegisteredIdentifier::class);

        $uses = array_map(static fn(OrganizationName $name): string => $name->use->value, $organizationNames);
        Assertion::eq(\count($uses), \count(array_unique($uses)), 'organizationNames must have unique OrganizationNameUse values');
    }
}
