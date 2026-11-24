<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/** The party is able or entitled to do something within operating scopes. `id` is the party id (the party's capabilities aggregate). */
final readonly class CapabilityAdded implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.party.capability_added';

    /**
     * @param list<array{scopeType: string, data: array<string, mixed>}> $scopes
     */
    public function __construct(
        public string $id,
        public int $version,
        public string $partyId,
        public string $capabilityId,
        public string $type,
        public array $scopes,
        public ?\DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
        public \DateTimeImmutable $addedAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
