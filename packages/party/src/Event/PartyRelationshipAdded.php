<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Event;

use ByDomain\ArchIM\Party\PartyRelationship\RelationshipName;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use ByDomain\ArchIM\Party\Roles\PartyRole;
use ByDomain\ArchIM\Validity;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class PartyRelationshipAdded
{
    public const string NAME = 'party.party_relationship_added';

    public function __construct(
        public PartyRelationshipId $partyRelationshipId,
        public RelationshipName $name,
        public PartyRole $from,
        public PartyRole $to,
        public Validity $validity,
        public \DateTimeImmutable $addedAt,
    ) {}
}
