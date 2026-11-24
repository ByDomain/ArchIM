<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Fixture;

use ByDomain\ArchIM\Ordering\PublishedLanguage\PublicEvent\OrderConfirmed;
use Ecotone\Modelling\Attribute\EventHandler;

/** Fails inside the command transaction, after the public event went to the outbox, when switched on. */
final class FailOnConfirmation
{
    public bool $fail = false;

    #[EventHandler(listenTo: OrderConfirmed::class, endpointId: 'fixture.fail_on_confirmation')]
    public function react(OrderConfirmed $event, array $metadata): void
    {
        if ($this->fail) {
            throw new \RuntimeException('Failure after the order was confirmed.');
        }
    }
}
