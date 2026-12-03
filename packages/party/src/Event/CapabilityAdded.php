<?php

declare(strict_types=1);

namespace ArchIM\Party\Event;

use ArchIM\Party\Capability\Capability;
use ArchIM\Party\PublishedLanguage\PartyId;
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
