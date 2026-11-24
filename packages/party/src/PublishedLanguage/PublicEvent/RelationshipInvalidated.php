<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/** A relationship holds only until `validTo` (the business date); `invalidatedAt` is the date of the operation. `id` is the relationship id. */
final readonly class RelationshipInvalidated implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.party.relationship_invalidated';

    public function __construct(
        public string $id,
        public int $version,
        public string $name,
        public string $fromPartyId,
        public string $fromRole,
        public string $toPartyId,
        public string $toRole,
        public \DateTimeImmutable $validTo,
        public \DateTimeImmutable $invalidatedAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
