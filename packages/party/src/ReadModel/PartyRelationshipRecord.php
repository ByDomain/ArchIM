<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\ReadModel;

use ByDomain\ArchIM\Party\PartyRelationship\RelationshipName;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use ByDomain\ArchIM\Validity;

final readonly class PartyRelationshipRecord
{
    public function __construct(
        public PartyRelationshipId $relationshipId,
        public PartyId $from,
        public PartyId $to,
        public RelationshipName $name,
        public Validity $validity,
        public \DateTimeImmutable $addedAt,
    ) {}
}
