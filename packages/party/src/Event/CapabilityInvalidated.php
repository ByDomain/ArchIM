<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Event;

use ByDomain\ArchIM\Party\PublishedLanguage\CapabilityId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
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
