<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Party\Person\PersonalData;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ByDomain\ArchIM\Party\Roles\Role;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class RegisterPerson
{
    /**
     * @param Role[]                 $roles
     * @param RegisteredIdentifier[] $registeredIdentifiers
     */
    public function __construct(
        #[TargetIdentifier]
        public PartyId $partyId,
        public PersonalData $personalData,
        public \DateTimeImmutable $registeredAt,
        public array $roles = [],
        public array $registeredIdentifiers = [],
    ) {
        Assertion::allIsInstanceOf($roles, Role::class, 'roles elements should be instance of ' . Role::class);
        Assertion::allIsInstanceOf($registeredIdentifiers, RegisteredIdentifier::class, 'registeredIdentifiers elements should be instance of ' . RegisteredIdentifier::class);
    }
}
