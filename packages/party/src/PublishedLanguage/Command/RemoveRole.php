<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Command;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\Roles\Role;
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
