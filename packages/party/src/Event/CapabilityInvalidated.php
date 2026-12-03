<?php

declare(strict_types=1);

namespace ArchIM\Party\Event;

use ArchIM\Party\PublishedLanguage\CapabilityId;
use ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class CapabilityInvalidated
{
    public const string NAME = 'party.capability_invalidated';

    public function __construct(
        public PartyId $partyId,
        public CapabilityId $capabilityId,
        public \DateTimeImmutable $validTo,
        public \DateTimeImmutable $invalidatedAt,
    ) {}
}
