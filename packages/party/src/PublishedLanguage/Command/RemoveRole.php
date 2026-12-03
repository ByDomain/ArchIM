<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage\Command;

use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\Roles\Role;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class RemoveRole
{
    public function __construct(
        #[TargetIdentifier]
        public PartyId $partyId,
        public Role $role,
        public \DateTimeImmutable $removedAt,
    ) {}
}
