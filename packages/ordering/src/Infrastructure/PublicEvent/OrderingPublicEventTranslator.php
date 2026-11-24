<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Infrastructure\PublicEvent;

use ByDomain\ArchIM\Messaging\SourceEvent;
use ByDomain\ArchIM\Ordering\Event;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLine;
use ByDomain\ArchIM\Ordering\PublishedLanguage\PublicEvent;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\EventBus;

/** Translates Ordering's private events into its public events, inside the command transaction. */
final class OrderingPublicEventTranslator
{
    #[EventHandler(listenTo: Event\OrderConfirmed::NAME, endpointId: 'ordering.public_event.order_confirmed')]
    public function orderConfirmed(Event\OrderConfirmed $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);

        $eventBus->publish(
            new PublicEvent\OrderConfirmed(
                id: $source->aggregateId,
                version: $source->version,
                processId: $event->processId,
                parties: $event->parties->toArray(),
                lines: array_map(static fn(OrderLine $line): array => $line->toArray(), $event->lines),
            ),
            metadata: $source->publicMetadata(),
        );
    }

    #[EventHandler(listenTo: Event\OrderCancelled::NAME, endpointId: 'ordering.public_event.order_cancelled')]
    public function orderCancelled(Event\OrderCancelled $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);

        $eventBus->publish(
            new PublicEvent\OrderCancelled($source->aggregateId, $source->version, $event->processId, $event->fulfillmentStarted),
            metadata: $source->publicMetadata(),
        );
    }

    #[EventHandler(listenTo: Event\OrderLineRemoved::NAME, endpointId: 'ordering.public_event.order_line_removed')]
    public function orderLineRemoved(Event\OrderLineRemoved $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        if (!$event->afterConfirmation) {
            return;
        }

        $source = SourceEvent::fromMetadata($metadata);

        $eventBus->publish(
            new PublicEvent\OrderLineRemoved($source->aggregateId, $source->version, $event->processId, (string) $event->lineId, (string) $event->reason),
            metadata: $source->publicMetadata(),
        );
    }
}
