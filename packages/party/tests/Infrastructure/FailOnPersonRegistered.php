<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure;

use ByDomain\ArchIM\Party\Event\PersonRegistered;
use Ecotone\Modelling\Attribute\EventHandler;

/** A synchronous reaction that fails after the registration was recorded, to prove the whole transaction rolls back. */
final class FailOnPersonRegistered
{
    public bool $fail = false;

    #[EventHandler]
    public function after(PersonRegistered $event): void
    {
        if ($this->fail) {
            throw new \RuntimeException('Failure after the person was registered.');
        }
    }
}
