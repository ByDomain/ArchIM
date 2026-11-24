<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Command;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class InvalidatePartyRelationship
{
    public function __construct(
        #[TargetIdentifier]
        public PartyRelationshipId $partyRelationshipId,
        public \DateTimeImmutable $validTo,
        public \DateTimeImmutable $invalidatedAt,
    ) {}
}
