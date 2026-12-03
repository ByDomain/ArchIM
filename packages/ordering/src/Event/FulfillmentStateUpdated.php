<?php

declare(strict_types=1);

namespace ArchIM\Ordering\Event;

use ArchIM\Ordering\PublishedLanguage\FulfillmentStatus;
use ArchIM\Ordering\PublishedLanguage\Issue;
use ArchIM\Ordering\PublishedLanguage\OrderId;
use ArchIM\Ordering\PublishedLanguage\OrderStatus;
use Ecotone\Modelling\Attribute\NamedEvent;

/** A progress report of the fulfiller and the order status it led to. */
#[NamedEvent(self::NAME)]
final readonly class FulfillmentStateUpdated
{
    public const string NAME = 'ordering.fulfillment_state_updated';

    /** @param list<Issue> $issues */
    public function __construct(
        public OrderId $orderId,
        public FulfillmentStatus $reported,
        public OrderStatus $status,
        public array $issues,
    ) {}
}
