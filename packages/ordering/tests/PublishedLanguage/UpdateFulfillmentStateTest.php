<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UpdateFulfillmentStateTest extends TestCase
{
    #[Test]
    public function progress_is_reported_without_issues(): void
    {
        $command = new UpdateFulfillmentState(self::orderId(), FulfillmentStatus::IN_PROGRESS);

        self::assertSame(FulfillmentStatus::IN_PROGRESS, $command->status);
        self::assertSame([], $command->issues);
    }

    #[Test]
    public function a_failure_carries_every_issue_that_caused_it(): void
    {
        $first = self::error();
        $second = self::error();

        $command = new UpdateFulfillmentState(self::orderId(), FulfillmentStatus::FAILED, [$first, $second]);

        self::assertSame([$first, $second], $command->issues);
    }

    #[Test]
    public function a_failure_cannot_be_reported_without_a_reason(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new UpdateFulfillmentState(self::orderId(), FulfillmentStatus::FAILED);
    }

    #[Test]
    public function a_completed_fulfillment_may_still_report_warnings(): void
    {
        $warning = Issue::warning('SOMETHING_ODD', new \DateTimeImmutable('2026-08-06T10:00:00+00:00'), []);

        $command = new UpdateFulfillmentState(self::orderId(), FulfillmentStatus::COMPLETED, [$warning]);

        self::assertSame([$warning], $command->issues);
    }

    #[Test]
    public function issues_must_be_a_list(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new UpdateFulfillmentState(self::orderId(), FulfillmentStatus::FAILED, ['first' => self::error()]);
    }

    private static function orderId(): OrderId
    {
        return OrderId::ofString('4b1039c3-0c67-458e-934c-60b5dee79856');
    }

    private static function error(): Issue
    {
        return Issue::error('SOMETHING_FAILED', new \DateTimeImmutable('2026-08-06T10:00:00+00:00'), []);
    }
}
