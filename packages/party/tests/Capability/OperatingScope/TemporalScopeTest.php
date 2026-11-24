<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TemporalScopeTest extends TestCase
{
    #[Test]
    public function should_expose_scope_type_constant(): void
    {
        self::assertSame('TEMPORAL', TemporalScope::always()->scopeType());
    }

    #[Test]
    public function should_throw_when_days_empty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TemporalScope([], '09:00', '17:00');
    }

    #[Test]
    public function should_throw_when_day_out_of_iso_range(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TemporalScope([0], '09:00', '17:00');
    }

    #[Test]
    public function should_create_always_available(): void
    {
        $scope = TemporalScope::always();

        self::assertSame(TemporalScope::ALL_DAYS, $scope->days);
        self::assertTrue($scope->isAvailable(TemporalScope::SUNDAY, '03:00'));
    }

    #[Test]
    public function should_create_working_hours(): void
    {
        $scope = TemporalScope::workingHours();

        self::assertFalse(in_array(TemporalScope::SATURDAY, $scope->days, true));
        self::assertTrue($scope->isAvailable(TemporalScope::WEDNESDAY, '12:00'));
        self::assertFalse($scope->isAvailable(TemporalScope::WEDNESDAY, '20:00'));
    }

    #[Test]
    public function should_satisfy_when_owner_covers_all_days_and_wider_time_range(): void
    {
        $owned = TemporalScope::workingDays('06:00', '22:00');
        $required = TemporalScope::workingDays('09:00', '17:00');

        self::assertTrue($owned->satisfies($required));
    }

    #[Test]
    public function should_not_satisfy_when_day_missing(): void
    {
        $owned = new TemporalScope([TemporalScope::MONDAY, TemporalScope::TUESDAY], '00:00', '23:59');
        $required = new TemporalScope([TemporalScope::MONDAY, TemporalScope::FRIDAY], '09:00', '17:00');

        self::assertFalse($owned->satisfies($required));
    }

    #[Test]
    public function should_not_satisfy_when_owner_time_range_too_narrow(): void
    {
        $owned = TemporalScope::workingDays('10:00', '16:00');
        $required = TemporalScope::workingDays('09:00', '17:00');

        self::assertFalse($owned->satisfies($required));
    }

    #[Test]
    public function should_throw_when_day_above_iso_range(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TemporalScope([8], '09:00', '17:00');
    }

    #[Test]
    public function should_not_satisfy_different_scope_type(): void
    {
        self::assertFalse(TemporalScope::always()->satisfies(ProductScope::of('dairy')));
    }

    #[Test]
    public function should_equal_when_days_and_time_range_match(): void
    {
        self::assertTrue(TemporalScope::workingHours()->equals(TemporalScope::workingHours()));
    }

    #[Test]
    public function should_not_equal_when_days_differ(): void
    {
        $withSaturday = new TemporalScope(
            [TemporalScope::MONDAY, TemporalScope::SATURDAY],
            '08:00',
            '18:00',
        );

        self::assertFalse($withSaturday->equals(TemporalScope::workingHours()));
    }

    #[Test]
    public function should_not_equal_when_time_range_differs(): void
    {
        self::assertFalse(
            TemporalScope::workingDays('08:00', '18:00')->equals(TemporalScope::workingDays('09:00', '17:00')),
        );
    }

    #[Test]
    public function should_not_equal_different_scope_type(): void
    {
        self::assertFalse(TemporalScope::always()->equals(ProductScope::of('dairy')));
    }
}
