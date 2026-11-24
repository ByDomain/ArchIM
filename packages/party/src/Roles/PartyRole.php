<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Roles;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;

final readonly class PartyRole
{
    public function __construct(
        public PartyId $partyId,
        public Role $role,
    ) {}

    public static function of(PartyId $partyId, Role|string $role): self
    {
        if (is_string($role)) {
            $role = Role::of($role);
        }

        return new self($partyId, $role);
    }

    public function equals(self $other): bool
    {
        return $this->partyId->equals($other->partyId) && $this->role->equals($other->role);
    }
}
