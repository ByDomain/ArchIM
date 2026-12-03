<?php

declare(strict_types=1);

namespace ArchIM\Party\Event;

use ArchIM\Party\Organization\OrganizationName;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ArchIM\Party\Roles\Role;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class OrganizationRegistered
{
    public const string NAME = 'party.organization_registered';

    /**
     * @param OrganizationName[] $organizationNames
     * @param Role[] $roles
     * @param RegisteredIdentifier[] $registeredIdentifiers
     */
    public function __construct(
        public PartyId $partyId,
        public array $organizationNames,
        public array $roles,
        public array $registeredIdentifiers,
        public \DateTimeImmutable $registeredAt,
    ) {}
}
