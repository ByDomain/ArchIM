<?php

declare(strict_types=1);

namespace ArchIM\Ordering\Infrastructure\Converter;

use ArchIM\Messaging\Reply\ReplyTo;
use ArchIM\Ordering\Event\OrderReachedFinalState;
use ArchIM\Ordering\PublishedLanguage\Issue;
use ArchIM\Ordering\PublishedLanguage\OrderId;
use ArchIM\Ordering\PublishedLanguage\OrderStatus;
use Ecotone\Messaging\Attribute\Converter;

/** The event crosses the durable `ordering.replies` channel, so it is stored in `enqueue` and read back. */
final class OrderReachedFinalStateConverter
{
    #[Converter]
    public function toArray(OrderReachedFinalState $event): array
    {
        return [
            'orderId' => (string) $event->orderId,
            'processId' => $event->processId,
            'status' => $event->status->value,
            'issues' => Issue::listToArray($event->issues),
            'replyTo' => $event->replyTo->toArray(),
        ];
    }

    #[Converter]
    public function fromArray(array $event): OrderReachedFinalState
    {
        return new OrderReachedFinalState(
            OrderId::ofString($event['orderId']),
            $event['processId'],
            OrderStatus::from($event['status']),
            Issue::listFromArray($event['issues']),
            ReplyTo::fromArray($event['replyTo']),
        );
    }
}
