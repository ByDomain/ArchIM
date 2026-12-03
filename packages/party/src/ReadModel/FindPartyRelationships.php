<?php

declare(strict_types=1);

namespace ArchIM\Party\ReadModel;

use ArchIM\Party\PublishedLanguage\PartyId;

/** Relationships the party takes part in, at either end, valid at `validAt` (now when null). */
final readonly class FindPartyRelationships
{
    public function __construct(
        public PartyId $partyId,
        public ?\DateTimeImmutable $validAt = null,
    ) {}
}
