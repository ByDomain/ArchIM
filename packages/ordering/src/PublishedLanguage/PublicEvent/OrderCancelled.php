<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/**
 * An order was cancelled by Ordering (not as the result of a failed fulfillment). When `fulfillmentStarted`, the
 * fulfiller of `processId` stops fulfilling it. `id` is the order id.
 */
final readonly class OrderCancelled implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.ordering.order_cancelled';

    public function __construct(
        public string $id,
        public int $version,
        public string $processId,
        public bool $fulfillmentStarted,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
