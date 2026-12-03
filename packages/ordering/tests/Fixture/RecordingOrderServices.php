<?php

declare(strict_types=1);

namespace ArchIM\Ordering\Fixture;

use ArchIM\Ordering\PublishedLanguage\Fulfillment\OrderServices;
use ArchIM\Ordering\PublishedLanguage\OrderId;

/** A local fulfiller. */
final class RecordingOrderServices implements OrderServices
{
    /** @var list<string> */
    public array $calls = [];

    public function startFulfillment(OrderId $orderId): void
    {
        $this->calls[] = 'start ' . $orderId;
    }

    public function cancelFulfillment(OrderId $orderId): void
    {
        $this->calls[] = 'cancel ' . $orderId;
    }
}
