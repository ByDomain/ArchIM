<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/**
 * The opportunity `id` with `party` moved to the open stage `stage`, won with `probability` percent as configured then.
 */
final readonly class OpportunityMoved implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.crm.opportunity_moved';

    public function __construct(
        public string $id,
        public int $version,
        public string $party,
        public string $stage,
        public int $probability,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
