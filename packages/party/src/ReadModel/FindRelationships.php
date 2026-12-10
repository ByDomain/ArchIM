<?php

declare(strict_types=1);

namespace ArchIM\Party\ReadModel;

use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\Roles\Role;

/**
 * Every relationship the party is at either end of, whatever its validity, or only those valid at `validAt`; with the
 * party in a role, when given.
 */
final readonly class FindRelationships
{
    public function __construct(
        public PartyId $partyId,
        public ?Role $role = null,
        public ?\DateTimeImmutable $validAt = null,
    ) {}
}
