<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage\Command;

use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class AddRegisteredIdentifier
{
    public function __construct(
        #[TargetIdentifier]
        public PartyId $partyId,
        public RegisteredIdentifier $registeredIdentifier,
        public \DateTimeImmutable $addedAt,
    ) {}
}
