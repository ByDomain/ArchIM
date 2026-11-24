<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/** Two parties, each in a role, are related. `id` is the relationship id. */
final readonly class RelationshipAdded implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.party.relationship_added';

    public function __construct(
        public string $id,
        public int $version,
        public string $name,
        public string $fromPartyId,
        public string $fromRole,
        public string $toPartyId,
        public string $toRole,
        public ?\DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
        public \DateTimeImmutable $addedAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
