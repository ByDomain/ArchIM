<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Event;

use ByDomain\ArchIM\Party\Capability\Capability;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class CapabilityAdded
{
    public const string NAME = 'party.capability_added';

    public function __construct(
        public PartyId $partyId,
        public Capability $capability,
        public \DateTimeImmutable $addedAt,
    ) {}
}
