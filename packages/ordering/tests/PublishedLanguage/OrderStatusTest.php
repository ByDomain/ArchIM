<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OrderStatusTest extends TestCase
{
    #[Test]
    public function lines_change_until_fulfillment_starts_and_an_order_ends_fulfilled_or_cancelled(): void
    {
        $modifiable = array_values(array_filter(OrderStatus::cases(), static fn(OrderStatus $status): bool => $status->canModifyLines()));
        $final = array_values(array_filter(OrderStatus::cases(), static fn(OrderStatus $status): bool => $status->isFinal()));

        self::assertSame([OrderStatus::DRAFT, OrderStatus::CONFIRMED], $modifiable);
        self::assertSame([OrderStatus::FULFILLED, OrderStatus::CANCELLED], $final);
    }

    #[Test]
    public function the_active_statuses_are_those_before_the_end(): void
    {
        self::assertSame(['draft', 'confirmed', 'pending_allocation', 'processing'], OrderStatuses::active()->values);
    }
}
