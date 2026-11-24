<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class QuantityScopeTest extends TestCase
{
    #[Test]
    public function should_expose_scope_type_constant(): void
    {
        self::assertSame('QUANTITY', QuantityScope::maxPerDay(10)->scopeType());
    }

    #[Test]
    public function should_create_unlimited_scope(): void
    {
        $scope = QuantityScope::unlimited();

        self::assertSame(QuantityPeriod::UNLIMITED, $scope->period);
        self::assertTrue($scope->allows(PHP_INT_MAX));
    }

    #[Test]
    public function should_throw_when_bounded_period_has_non_positive_max(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new QuantityScope(0, QuantityPeriod::PER_DAY);
    }

    #[Test]
    public function should_allow_zero_for_unlimited_period(): void
    {
        $scope = new QuantityScope(0, QuantityPeriod::UNLIMITED);

        self::assertTrue($scope->allows(100));
    }

    #[Test]
    public function should_satisfy_when_same_period_and_owner_has_at_least_required_max(): void
    {
        $owned = QuantityScope::maxPerDay(20);
        $required = QuantityScope::maxPerDay(10);

        self::assertTrue($owned->satisfies($required));
    }

    #[Test]
    public function should_not_satisfy_when_same_period_and_owner_has_less(): void
    {
        self::assertFalse(QuantityScope::maxPerDay(5)->satisfies(QuantityScope::maxPerDay(10)));
    }

    #[Test]
    public function should_not_satisfy_when_periods_differ(): void
    {
        self::assertFalse(QuantityScope::maxPerDay(100)->satisfies(QuantityScope::maxPerWeek(10)));
    }

    #[Test]
    public function should_always_satisfy_when_owner_is_unlimited(): void
    {
        self::assertTrue(QuantityScope::unlimited()->satisfies(QuantityScope::maxPerDay(999)));
    }

    #[Test]
    public function should_always_satisfy_when_requirement_is_unlimited(): void
    {
        self::assertTrue(QuantityScope::maxPerDay(5)->satisfies(QuantityScope::unlimited()));
    }

    #[Test]
    public function should_not_satisfy_different_scope_type(): void
    {
        self::assertFalse(QuantityScope::maxPerDay(10)->satisfies(LocationScope::of('Warsaw')));
    }

    #[Test]
    public function should_allow_quantity_within_max(): void
    {
        $scope = QuantityScope::maxPerDay(10);

        self::assertTrue($scope->allows(10));
        self::assertTrue($scope->allows(5));
        self::assertFalse($scope->allows(11));
    }

    #[Test]
    public function should_create_bounded_scopes_for_all_periods(): void
    {
        self::assertSame(QuantityPeriod::PER_WEEK, QuantityScope::maxPerWeek(5)->period);
        self::assertSame(QuantityPeriod::PER_MONTH, QuantityScope::maxPerMonth(20)->period);
        self::assertSame(QuantityPeriod::PER_YEAR, QuantityScope::maxPerYear(200)->period);
    }

    #[Test]
    public function should_equal_when_max_and_period_match(): void
    {
        self::assertTrue(QuantityScope::maxPerDay(10)->equals(QuantityScope::maxPerDay(10)));
    }

    #[Test]
    public function should_not_equal_when_max_differs(): void
    {
        self::assertFalse(QuantityScope::maxPerDay(10)->equals(QuantityScope::maxPerDay(20)));
    }

    #[Test]
    public function should_not_equal_when_period_differs(): void
    {
        self::assertFalse(QuantityScope::maxPerDay(10)->equals(QuantityScope::maxPerWeek(10)));
    }

    #[Test]
    public function should_not_equal_different_scope_type(): void
    {
        self::assertFalse(QuantityScope::maxPerDay(10)->equals(LocationScope::of('Warsaw')));
    }
}
