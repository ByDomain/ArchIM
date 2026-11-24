<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OrderFinishedTest extends TestCase
{
    #[Test]
    public function should_report_a_fulfilled_order(): void
    {
        $reply = self::finished(OrderStatus::FULFILLED);

        self::assertTrue($reply->isFulfilled());
        self::assertFalse($reply->isFailed());
    }

    #[Test]
    public function should_report_a_cancellation_with_an_error_as_failed(): void
    {
        $reply = self::finished(OrderStatus::CANCELLED, Issue::error('FAILED', new \DateTimeImmutable('2026-10-26'), []));

        self::assertFalse($reply->isFulfilled());
        self::assertTrue($reply->isFailed());
    }

    #[Test]
    public function should_report_a_cancellation_without_an_error_as_not_failed(): void
    {
        $reply = self::finished(OrderStatus::CANCELLED, Issue::warning('LATE', new \DateTimeImmutable('2026-10-26'), []));

        self::assertFalse($reply->isFulfilled());
        self::assertFalse($reply->isFailed());
    }

    #[Test]
    public function should_reject_issues_that_are_not_a_list(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new OrderFinished(OrderId::random(), 'process', OrderStatus::CANCELLED, ['a' => Issue::error('FAILED', new \DateTimeImmutable('2026-10-26'), [])], []);
    }

    private static function finished(OrderStatus $status, Issue ...$issues): OrderFinished
    {
        return new OrderFinished(OrderId::random(), 'process', $status, array_values($issues), ['invoiceId' => 'i-1']);
    }
}
