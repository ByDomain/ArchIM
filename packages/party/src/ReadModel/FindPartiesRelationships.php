<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\ReadModel;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;

/** Relationships from the party `from` to the party `to`, valid at `validAt` (now when null). */
final readonly class FindPartiesRelationships
{
    public function __construct(
        public PartyId $from,
        public PartyId $to,
        public ?\DateTimeImmutable $validAt = null,
    ) {}
}
