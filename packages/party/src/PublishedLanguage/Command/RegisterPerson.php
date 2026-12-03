<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage\Command;

use ArchIM\Party\Person\PersonalData;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ArchIM\Party\Roles\Role;
use Assert\Assertion;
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
