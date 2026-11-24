<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Command;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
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
