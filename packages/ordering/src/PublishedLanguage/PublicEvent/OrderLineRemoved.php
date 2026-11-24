<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/**
 * A line was removed from a confirmed order, with the reason: the fulfiller of `processId` stops fulfilling it.
 * Lines of a draft are not published; the fulfiller learns the lines from `order_confirmed`. `id` is the order id.
 */
final readonly class OrderLineRemoved implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.ordering.order_line_removed';

    public function __construct(
        public string $id,
        public int $version,
        public string $processId,
        public string $lineId,
        public string $reason,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
