<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Party\Capability\Capability;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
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
