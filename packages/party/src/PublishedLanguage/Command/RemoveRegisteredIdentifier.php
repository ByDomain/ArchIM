<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Command;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final class RemoveRegisteredIdentifier
{
    public function __construct(
        #[TargetIdentifier]
        public readonly PartyId $partyId,
        public readonly RegisteredIdentifier $registeredIdentifier,
        public \DateTimeImmutable $removedAt,
    ) {}
}
