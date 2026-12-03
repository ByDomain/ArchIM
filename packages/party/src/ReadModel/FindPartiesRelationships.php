<?php

declare(strict_types=1);

namespace ArchIM\Party\ReadModel;

use ArchIM\Party\PublishedLanguage\PartyId;

/** Relationships from the party `from` to the party `to`, valid at `validAt` (now when null). */
final readonly class FindPartiesRelationships
{
    public function __construct(
        public PartyId $from,
        public PartyId $to,
        public ?\DateTimeImmutable $validAt = null,
    ) {}
}
