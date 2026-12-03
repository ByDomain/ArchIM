<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage\Command;

use ArchIM\Party\PartyRelationship\RelationshipName;
use ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use ArchIM\Party\Roles\PartyRole;
use ArchIM\Validity;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class AddPartyRelationship
{
    public function __construct(
        #[TargetIdentifier]
        public PartyRelationshipId $partyRelationshipId,
        public PartyRole $from,
        public PartyRole $to,
        public RelationshipName $name,
        public Validity $validity,
        public \DateTimeImmutable $addedAt,
    ) {}
}
