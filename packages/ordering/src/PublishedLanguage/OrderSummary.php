<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage;

/**
 * An order as it stands: its process, its status with the issues its fulfiller reported, its order-level parties and
 * its current lines, in the shapes Ordering publishes them in.
 */
final readonly class OrderSummary
{
    /**
     * @param list<Issue>        $issues
     * @param list<PartyInOrder> $parties
     * @param list<OrderLine>    $lines
     */
    public function __construct(
        public OrderId $orderId,
        public string $processId,
        public OrderStatus $status,
        public array $issues,
        public array $parties,
        public array $lines,
    ) {}
}
