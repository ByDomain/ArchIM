<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/**
 * An order was confirmed: the fulfiller of `processId` starts fulfilling it. Carries everything a fulfiller in another
 * deployment needs, so it does not call back. `id` is the order id.
 */
final readonly class OrderConfirmed implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.ordering.order_confirmed';

    /**
     * @param list<array<string, mixed>> $parties order-level parties: `{partySnapshot: {partyId, name, addresses, identifiers}, roles}`
     * @param list<array<string, mixed>> $lines `{id, productId, quantity, specification, parties, pricing}`
     */
    public function __construct(
        public string $id,
        public int $version,
        public string $processId,
        public array $parties,
        public array $lines,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
