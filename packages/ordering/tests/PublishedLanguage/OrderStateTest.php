<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OrderStateTest extends TestCase
{
    #[Test]
    public function only_a_fulfilled_order_reports_fulfilled(): void
    {
        self::assertTrue(new OrderState(OrderStatus::FULFILLED)->isFulfilled());
        self::assertFalse(new OrderState(OrderStatus::PROCESSING)->isFulfilled());
        self::assertFalse(new OrderState(OrderStatus::CANCELLED)->isFulfilled());
    }

    #[Test]
    #[DataProvider('statuses')]
    public function active_follows_the_active_status_set(OrderStatus $status): void
    {
        self::assertSame(
            OrderStatuses::active()->contains($status),
            new OrderState($status)->isActive(),
        );
    }

    /**
     * @return iterable<array{OrderStatus}>
     */
    public static function statuses(): iterable
    {
        foreach (OrderStatus::cases() as $status) {
            yield $status->value => [$status];
        }
    }

    #[Test]
    public function a_cancellation_only_reports_failed_when_something_went_wrong(): void
    {
        self::assertFalse(new OrderState(OrderStatus::CANCELLED)->isFailed());
        self::assertTrue(new OrderState(OrderStatus::CANCELLED, [self::error()])->isFailed());
        self::assertFalse(new OrderState(OrderStatus::FULFILLED)->isFailed());
    }

    #[Test]
    public function a_cancellation_carrying_only_warnings_did_not_fail(): void
    {
        self::assertFalse(new OrderState(OrderStatus::CANCELLED, [self::warning()])->isFailed());
        self::assertTrue(new OrderState(OrderStatus::CANCELLED, [self::warning(), self::error()])->isFailed());
    }

    #[Test]
    public function a_fulfilled_order_may_carry_warnings_without_having_failed(): void
    {
        $result = new OrderState(OrderStatus::FULFILLED, [self::warning()]);

        self::assertTrue($result->isFulfilled());
        self::assertFalse($result->isFailed());
    }

    #[Test]
    public function every_reported_issue_is_kept(): void
    {
        $first = self::error();
        $second = self::warning();

        $result = new OrderState(OrderStatus::CANCELLED, [$first, $second]);

        self::assertSame([$first, $second], $result->issues);
        self::assertSame([$first->toArray(), $second->toArray()], Issue::listToArray($result->issues));
    }

    private static function error(): Issue
    {
        return Issue::error('SOMETHING_FAILED', new \DateTimeImmutable('2026-08-06T10:00:00+00:00'), []);
    }

    private static function warning(): Issue
    {
        return Issue::warning('SOMETHING_ODD', new \DateTimeImmutable('2026-08-06T10:00:00+00:00'), []);
    }
}
