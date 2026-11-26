<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure;

use ByDomain\ArchIM\Product\Event\ProductRelationshipInvalidated;
use Ecotone\Modelling\Attribute\EventHandler;

/** Fails the transaction of the second relationship invalidated, once. */
final class FailOnSecondRelationshipInvalidated
{
    private int $seen = 0;

    #[EventHandler(endpointId: 'fixture.fail_on_second_relationship_invalidated')]
    public function after(ProductRelationshipInvalidated $event): void
    {
        if (++$this->seen === 2) {
            throw new \RuntimeException('Failure while ending the second relationship.');
        }
    }
}
