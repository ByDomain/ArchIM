<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/** The party no longer plays a role. `id` is the party id. */
final readonly class RoleRemoved implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.party.role_removed';

    public function __construct(
        public string $id,
        public int $version,
        public string $role,
        public \DateTimeImmutable $removedAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
