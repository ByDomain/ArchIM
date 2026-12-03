<?php

declare(strict_types=1);

namespace ArchIM\Party\Event;

use ArchIM\Party\Person\PersonalData;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ArchIM\Party\Roles\Role;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class PersonRegistered
{
    public const string NAME = 'party.person_registered';

    /**
     * @param Role[] $roles
     * @param RegisteredIdentifier[] $registeredIdentifiers
     */
    public function __construct(
        public PartyId $partyId,
        public PersonalData $personalData,
        public array $roles,
        public array $registeredIdentifiers,
        public \DateTimeImmutable $registeredAt,
    ) {}
}
