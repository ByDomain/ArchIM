<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/**
 * The opportunity `id` with `party` was lost at `lostAt` for `reason`. Final.
 */
final readonly class OpportunityLost implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.crm.opportunity_lost';

    public function __construct(
        public string $id,
        public int $version,
        public string $party,
        public string $reason,
        public \DateTimeImmutable $lostAt,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
