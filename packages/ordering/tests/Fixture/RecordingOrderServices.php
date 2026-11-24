<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Fixture;

use ByDomain\ArchIM\Ordering\PublishedLanguage\Fulfillment\OrderServices;
use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderId;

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
