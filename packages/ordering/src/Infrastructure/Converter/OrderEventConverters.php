<?php

declare(strict_types=1);

namespace ArchIM\Ordering\Infrastructure\Converter;

use ArchIM\Messaging\Reply\ReplyTo;
use ArchIM\Ordering\Event\FulfillmentStateUpdated;
use ArchIM\Ordering\Event\OrderCancelled;
use ArchIM\Ordering\Event\OrderConfirmed;
use ArchIM\Ordering\Event\OrderLineAdded;
use ArchIM\Ordering\Event\OrderLineRemoved;
use ArchIM\Ordering\Event\OrderPlaced;
use ArchIM\Ordering\PublishedLanguage\FulfillmentStatus;
use ArchIM\Ordering\PublishedLanguage\Issue;
use ArchIM\Ordering\PublishedLanguage\OrderId;
use ArchIM\Ordering\PublishedLanguage\OrderLine;
use ArchIM\Ordering\PublishedLanguage\OrderLineId;
use ArchIM\Ordering\PublishedLanguage\OrderParties;
use ArchIM\Ordering\PublishedLanguage\OrderStatus;
use Ecotone\Messaging\Attribute\Converter;

/**
 * Hand-written converters of Ordering's private events for the event store. The stored shape is the published shape of
 * the values (`OrderLine::toArray()`, `OrderParties::toArray()`, `Issue::toArray()`), so it changes only together with
 * the published language. `OrderReachedFinalState` has its own converter (`OrderReachedFinalStateConverter`).
 */
final class OrderEventConverters
{
    #[Converter]
    public function fromOrderPlaced(OrderPlaced $event): array
    {
        return [
            'orderId' => (string) $event->orderId,
            'processId' => $event->processId,
            'parties' => $event->parties->toArray(),
            'lines' => self::lines($event->lines),
            'replyTo' => $event->replyTo?->toArray(),
        ];
    }

    #[Converter]
    public function toOrderPlaced(array $event): OrderPlaced
    {
        return new OrderPlaced(
            OrderId::ofString($event['orderId']),
            $event['processId'],
            OrderParties::fromArray($event['parties']),
            array_map(OrderLine::fromArray(...), $event['lines']),
            $event['replyTo'] === null ? null : ReplyTo::fromArray($event['replyTo']),
        );
    }

    #[Converter]
    public function fromOrderLineAdded(OrderLineAdded $event): array
    {
        return ['orderId' => (string) $event->orderId, 'line' => $event->line->toArray(), 'reason' => $event->reason];
    }

    #[Converter]
    public function toOrderLineAdded(array $event): OrderLineAdded
    {
        return new OrderLineAdded(OrderId::ofString($event['orderId']), OrderLine::fromArray($event['line']), $event['reason']);
    }

    #[Converter]
    public function fromOrderLineRemoved(OrderLineRemoved $event): array
    {
        return [
            'orderId' => (string) $event->orderId,
            'processId' => $event->processId,
            'lineId' => (string) $event->lineId,
            'reason' => $event->reason,
            'afterConfirmation' => $event->afterConfirmation,
        ];
    }

    #[Converter]
    public function toOrderLineRemoved(array $event): OrderLineRemoved
    {
        return new OrderLineRemoved(OrderId::ofString($event['orderId']), $event['processId'], OrderLineId::ofString($event['lineId']), $event['reason'], $event['afterConfirmation']);
    }

    #[Converter]
    public function fromOrderConfirmed(OrderConfirmed $event): array
    {
        return [
            'orderId' => (string) $event->orderId,
            'processId' => $event->processId,
            'parties' => $event->parties->toArray(),
            'lines' => self::lines($event->lines),
        ];
    }

    #[Converter]
    public function toOrderConfirmed(array $event): OrderConfirmed
    {
        return new OrderConfirmed(
            OrderId::ofString($event['orderId']),
            $event['processId'],
            OrderParties::fromArray($event['parties']),
            array_map(OrderLine::fromArray(...), $event['lines']),
        );
    }

    #[Converter]
    public function fromOrderCancelled(OrderCancelled $event): array
    {
        return ['orderId' => (string) $event->orderId, 'processId' => $event->processId, 'fulfillmentStarted' => $event->fulfillmentStarted];
    }

    #[Converter]
    public function toOrderCancelled(array $event): OrderCancelled
    {
        return new OrderCancelled(OrderId::ofString($event['orderId']), $event['processId'], $event['fulfillmentStarted']);
    }

    #[Converter]
    public function fromFulfillmentStateUpdated(FulfillmentStateUpdated $event): array
    {
        return [
            'orderId' => (string) $event->orderId,
            'reported' => $event->reported->value,
            'status' => $event->status->value,
            'issues' => Issue::listToArray($event->issues),
        ];
    }

    #[Converter]
    public function toFulfillmentStateUpdated(array $event): FulfillmentStateUpdated
    {
        return new FulfillmentStateUpdated(
            OrderId::ofString($event['orderId']),
            FulfillmentStatus::from($event['reported']),
            OrderStatus::from($event['status']),
            Issue::listFromArray($event['issues']),
        );
    }

    /**
     * @param list<OrderLine> $lines
     *
     * @return list<array<string, mixed>>
     */
    private static function lines(array $lines): array
    {
        return array_map(static fn(OrderLine $line): array => $line->toArray(), $lines);
    }
}
