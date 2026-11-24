<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\Fulfillment;

use ByDomain\ArchIM\Ordering\PublishedLanguage\Fulfillment\OrderServices;

/**
 * Local fulfillers by process id. A process without a local fulfiller gets `NoLocalFulfillment`: its fulfiller lives
 * in another deployment and reacts to the public events instead.
 */
final readonly class OrderServicesLocator
{
    /** @param array<string, OrderServices> $byProcess */
    public function __construct(private array $byProcess = []) {}

    public function forProcess(string $processId): OrderServices
    {
        return $this->byProcess[$processId] ?? new NoLocalFulfillment();
    }
}
