<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/** The party plays a role from now on. `id` is the party id. */
final readonly class RoleAdded implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.party.role_added';

    public function __construct(
        public string $id,
        public int $version,
        public string $role,
        public \DateTimeImmutable $addedAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
