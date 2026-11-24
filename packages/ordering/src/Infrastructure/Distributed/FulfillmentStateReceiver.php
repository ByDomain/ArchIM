<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Infrastructure\Distributed;

use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderGateway;
use ByDomain\ArchIM\Ordering\PublishedLanguage\UpdateFulfillmentState;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\Distributed;

/**
 * Progress reports of fulfillers in other deployments:
 * `DistributedBus::sendCommand('ordering', 'ordering.update_fulfillment_state', '{"orderId": …, "status": …, "issues": […]}', 'application/json')`.
 * A repeated report of the final state is ignored by the order, so the sender may retry.
 */
final class FulfillmentStateReceiver
{
    public const string UPDATE_FULFILLMENT_STATE = 'ordering.update_fulfillment_state';

    /** @param array{orderId: string, status: string, issues?: list<array<string, mixed>>} $command */
    #[Distributed]
    #[CommandHandler(self::UPDATE_FULFILLMENT_STATE, endpointId: 'ordering.distributed.update_fulfillment_state')]
    public function receive(array $command, #[Reference] OrderGateway $orders): void
    {
        $orders->updateFulfillmentState(UpdateFulfillmentState::fromArray($command));
    }
}
