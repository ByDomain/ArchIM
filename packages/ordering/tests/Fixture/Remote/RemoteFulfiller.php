<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Fixture\Remote;

use ByDomain\ArchIM\Ordering\Infrastructure\Config\OrderingConfig;
use ByDomain\ArchIM\Ordering\Infrastructure\Distributed\FulfillmentStateReceiver;
use ByDomain\ArchIM\Ordering\PublishedLanguage\PublicEvent\OrderConfirmed;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\Distributed;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\DistributedBus;

/**
 * A fulfiller in another deployment: knows Ordering only by its public event and its Distributed Bus command. It
 * fulfils the orders of its process at once, and fails those whose first line asks for it.
 */
final class RemoteFulfiller
{
    public function __construct(private readonly string $processId) {}

    /** @param array<string, mixed> $order */
    #[Distributed]
    #[EventHandler(listenTo: OrderConfirmed::PUBLIC_NAME, endpointId: 'remote.fulfiller.order_confirmed')]
    public function whenOrderConfirmed(array $order, #[Reference] DistributedBus $distributedBus): void
    {
        if ($order['processId'] !== $this->processId) {
            return;
        }

        $fails = ($order['lines'][0]['specification']['outcome'] ?? null) === 'fail';
        $report = $fails
            ? ['orderId' => $order['id'], 'status' => 'failed', 'issues' => [['code' => 'PARTNER_UNAVAILABLE', 'severity' => 'error', 'foundAt' => '2026-11-25T10:00:00+00:00', 'context' => []]]]
            : ['orderId' => $order['id'], 'status' => 'completed'];

        $distributedBus->sendCommand(OrderingConfig::SERVICE_NAME, FulfillmentStateReceiver::UPDATE_FULFILLMENT_STATE, json_encode($report, \JSON_THROW_ON_ERROR), 'application/json');
    }
}
