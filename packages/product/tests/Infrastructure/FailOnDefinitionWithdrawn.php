<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure;

use ByDomain\ArchIM\Product\Event\DefinitionWithdrawn;
use Ecotone\Modelling\Attribute\EventHandler;

/** Fails the withdrawal's transaction after the definition was withdrawn and its housekeeping message enqueued. */
final class FailOnDefinitionWithdrawn
{
    #[EventHandler(endpointId: 'fixture.fail_on_definition_withdrawn')]
    public function after(DefinitionWithdrawn $event): void
    {
        throw new \RuntimeException('Failure after the definition was withdrawn.');
    }
}
