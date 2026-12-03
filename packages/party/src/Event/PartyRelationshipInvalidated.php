<?php

declare(strict_types=1);

namespace ArchIM\Party\Event;

use ArchIM\Party\PartyRelationship\RelationshipName;
use ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use ArchIM\Party\Roles\PartyRole;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class PartyRelationshipInvalidated
{
    public const string NAME = 'party.party_relationship_invalidated';

    public function __construct(
        public PartyRelationshipId $partyRelationshipId,
        public RelationshipName $name,
        public PartyRole $from,
        public PartyRole $to,
        public \DateTimeImmutable $validTo,
        public \DateTimeImmutable $invalidatedAt,
    ) {}
}
