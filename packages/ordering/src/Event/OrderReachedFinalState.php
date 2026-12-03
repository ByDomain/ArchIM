<?php

declare(strict_types=1);

namespace ArchIM\Ordering\Event;

use ArchIM\Messaging\Reply\ReplyTo;
use ArchIM\Ordering\PublishedLanguage\Issue;
use ArchIM\Ordering\PublishedLanguage\OrderId;
use ArchIM\Ordering\PublishedLanguage\OrderStatus;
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
