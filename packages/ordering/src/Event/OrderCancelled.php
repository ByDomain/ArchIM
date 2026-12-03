<?php

declare(strict_types=1);

namespace ArchIM\Ordering\Event;

use ArchIM\Ordering\PublishedLanguage\OrderId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class OrderCancelled
{
    public const string NAME = 'ordering.order_cancelled';

    public function __construct(
        public OrderId $orderId,
        public string $processId,
        public bool $fulfillmentStarted,
    ) {}
}
