<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Event;

use ByDomain\ArchIM\Messaging\Reply\ReplyTo;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Issue;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderStatus;
use Ecotone\Modelling\Attribute\NamedEvent;

/** Recorded only for an order with a reply address; feeds `OrderFinishedReplier` over the durable `ordering.replies` channel. */
#[NamedEvent(self::NAME)]
final readonly class OrderReachedFinalState
{
    public const string NAME = 'ordering.order_reached_final_state';

    /** @param list<Issue> $issues */
    public function __construct(
        public OrderId $orderId,
        public string $processId,
        public OrderStatus $status,
        public array $issues,
        public ReplyTo $replyTo,
    ) {}
}
