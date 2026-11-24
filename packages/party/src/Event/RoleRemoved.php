<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Event;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\Roles\Role;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class RoleRemoved
{
    public const string NAME = 'party.role_removed';

    public function __construct(
        public PartyId $partyId,
        public Role $role,
        public \DateTimeImmutable $removedAt,
    ) {}
}
