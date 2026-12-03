<?php

declare(strict_types=1);

namespace ArchIM\Party\PublishedLanguage\PublicEvent;

use ArchIM\Messaging\FactOfAggregate;
use ArchIM\Messaging\PublicEvent;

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
