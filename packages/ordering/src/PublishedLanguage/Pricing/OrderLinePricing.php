<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Pricing;

use ByDomain\ArchIM\Quantity\Money\Money;

/**
 * The price of an order line as the orderer computed it: a snapshot Ordering records and never interprets. Ordering
 * computes no totals and groups no taxes; that belongs to whoever bills the order. A priced snapshot carries the moment
 * the price comes from (`pricedAt`), the only business time in Ordering: the price agreed then holds even if the
 * pricing rules change before the order is fulfilled.
 */
interface OrderLinePricing
{
    /** @return array<string, mixed> */
    public function toArray(): array;

    public function unit(): Money;

    public function total(): Money;

    /** @return list<PriceBreakdown> */
    public function breakdown(): array;

    public function isDefinitive(): bool;

    public function type(): string;

    public function equals(self $other): bool;
}
