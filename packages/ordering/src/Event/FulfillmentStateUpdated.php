<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Event;

use ByDomain\ArchIM\Ordering\PublishedLanguage\FulfillmentStatus;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Issue;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderStatus;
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
