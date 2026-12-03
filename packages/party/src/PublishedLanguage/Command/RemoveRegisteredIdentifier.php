<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage\Command;

use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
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
