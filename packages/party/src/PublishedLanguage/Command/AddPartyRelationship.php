<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Command;

use ByDomain\ArchIM\Party\PartyRelationship\RelationshipName;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use ByDomain\ArchIM\Party\Roles\PartyRole;
use ByDomain\ArchIM\Validity;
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
