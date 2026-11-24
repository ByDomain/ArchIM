<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Event;

use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;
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
