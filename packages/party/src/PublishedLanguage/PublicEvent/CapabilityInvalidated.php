<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/** A capability holds only until `validTo` (the business date); `invalidatedAt` is the date of the operation. `id` is the party id (the party's capabilities aggregate). */
final readonly class CapabilityInvalidated implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.party.capability_invalidated';

    public function __construct(
        public string $id,
        public int $version,
        public string $partyId,
        public string $capabilityId,
        public \DateTimeImmutable $validTo,
        public \DateTimeImmutable $invalidatedAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
