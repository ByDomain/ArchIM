<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage\Command;

use ArchIM\Party\Capability\Capability;
use ArchIM\Party\PublishedLanguage\PartyId;
use Assert\Assertion;
use Ecotone\Modelling\Attribute\TargetIdentifier;

final readonly class AddCapability
{
    public function __construct(
        #[TargetIdentifier]
        public PartyId $partyId,
        public Capability $capability,
        public \DateTimeImmutable $addedAt,
    ) {
        Assertion::true($partyId->equals($capability->partyId), 'AddCapability.partyId must match capability.partyId');
    }
}
