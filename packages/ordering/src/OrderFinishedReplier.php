<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering;

use ByDomain\ArchIM\Messaging\Reply\ReplySender;
use ByDomain\ArchIM\Ordering\Event\OrderReachedFinalState;
use ByDomain\ArchIM\Ordering\Infrastructure\Config\OrderingConfig;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderFinished;
use Ecotone\Messaging\Attribute\Asynchronous;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\CommandBus;
use Ecotone\Modelling\DistributedBus;

/**
 * Sends `OrderFinished` to the orderer's reply address. Asynchronous on the durable `ordering.replies` channel, so the reply
 * leaves only after the order's final state committed and survives a broker failure.
 */
final class OrderFinishedReplier
{
    #[Asynchronous(OrderingConfig::ASYNC_CHANNEL)]
    #[EventHandler(listenTo: OrderReachedFinalState::NAME, endpointId: 'ordering.order_finished_reply')]
    public function reply(OrderReachedFinalState $event, #[Reference] CommandBus $commandBus, #[Reference] DistributedBus $distributedBus): void
    {
        new ReplySender($commandBus, $distributedBus)->reply(
            $event->replyTo,
            new OrderFinished($event->orderId, $event->processId, $event->status, $event->issues, $event->replyTo->context),
        );
    }
}
