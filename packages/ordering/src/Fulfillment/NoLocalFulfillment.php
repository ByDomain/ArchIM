<?php

declare(strict_types=1);

namespace ArchIM\Ordering\Fulfillment;

use ArchIM\Ordering\PublishedLanguage\Fulfillment\OrderServices;
use ArchIM\Ordering\PublishedLanguage\OrderId;

/** The process is fulfilled in another deployment, through `public.ordering.order_confirmed` / `order_cancelled`. */
final class NoLocalFulfillment implements OrderServices
{
    public function startFulfillment(OrderId $orderId): void {}

    public function cancelFulfillment(OrderId $orderId): void {}
}
