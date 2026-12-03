<?php

declare(strict_types=1);

namespace ArchIM\Party\Event;

use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\Roles\Role;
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
