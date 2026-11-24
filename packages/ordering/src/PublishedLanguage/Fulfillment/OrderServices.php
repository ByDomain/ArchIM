<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Fulfillment;

use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;

/**
 * SPI of a fulfiller deployed in the same runtime as Ordering, registered for its process id. It is called
 * synchronously when an order of the process is confirmed or cancelled and reads what it needs through
 * `OrderGateway`; it reports progress with `OrderGateway::updateFulfillmentState()`.
 *
 * A fulfiller in another deployment does not implement it: it subscribes to `public.ordering.order_confirmed` and
 * `public.ordering.order_cancelled` of its process and reports progress over the Distributed Bus
 * (`FulfillmentStateReceiver::UPDATE_FULFILLMENT_STATE` on the `ordering` service).
 */
interface OrderServices
{
    public function startFulfillment(OrderId $orderId): void;

    public function cancelFulfillment(OrderId $orderId): void;
}
