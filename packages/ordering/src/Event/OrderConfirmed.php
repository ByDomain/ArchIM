<?php

declare(strict_types=1);

namespace ArchIM\Ordering\Event;

use ArchIM\Ordering\PublishedLanguage\OrderId;
use ArchIM\Ordering\PublishedLanguage\OrderLine;
use ArchIM\Ordering\PublishedLanguage\OrderParties;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class OrderConfirmed
{
    public const string NAME = 'ordering.order_confirmed';

    /** @param list<OrderLine> $lines */
    public function __construct(
        public OrderId $orderId,
        public string $processId,
        public OrderParties $parties,
        public array $lines,
    ) {}
}
