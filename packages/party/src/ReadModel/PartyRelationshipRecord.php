<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\ReadModel;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyRelationshipId;

final readonly class PartyRelationshipRecord
{
    public function __construct(
        public PartyRelationshipId $relationshipId,
        public string $name,
        public PartyId $fromPartyId,
        public string $fromRole,
        public PartyId $toPartyId,
        public string $toRole,
        public ?\DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
        public \DateTimeImmutable $addedAt,
    ) {}
}
