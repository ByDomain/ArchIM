<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability\OperatingScope;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The edges of the operating scopes: a scope satisfies a requirement it exactly meets. */
final class ScopeBoundariesTest extends TestCase
{
    #[Test]
    public function a_quantity_of_one_is_a_bounded_limit_and_the_same_limit_satisfies(): void
    {
        $one = new QuantityScope(1, QuantityPeriod::PER_DAY);

        self::assertTrue($one->satisfies(new QuantityScope(1, QuantityPeriod::PER_DAY)));
        self::assertFalse($one->satisfies(new QuantityScope(2, QuantityPeriod::PER_DAY)));
    }

    #[Test]
    public function a_skill_level_satisfies_its_own_rank_and_is_named_by_its_level(): void
    {
        self::assertTrue(SkillLevelScope::mid()->satisfies(SkillLevelScope::mid()));
        self::assertTrue(SkillLevelScope::mid()->isAtLeast(SkillLevelScope::mid()));
        self::assertFalse(SkillLevelScope::mid()->satisfies(SkillLevelScope::senior()));
        self::assertTrue(SkillLevelScope::of('junior')->equals(SkillLevelScope::junior()));
        self::assertTrue(SkillLevelScope::of('Mid')->equals(SkillLevelScope::mid()));
        self::assertTrue(SkillLevelScope::of('SENIOR')->equals(SkillLevelScope::senior()));
    }

    #[Test]
    public function working_days_are_monday_to_friday(): void
    {
        self::assertSame([1, 2, 3, 4, 5], TemporalScope::workingDays('08:00', '16:00')->days);
    }

    #[Test]
    public function hours_satisfy_a_requirement_within_them_edges_included(): void
    {
        $hours = TemporalScope::workingDays('08:00', '16:00');

        self::assertTrue($hours->satisfies(TemporalScope::workingDays('08:00', '16:00')));
        self::assertFalse($hours->satisfies(TemporalScope::workingDays('07:59', '12:00')));
        self::assertFalse($hours->satisfies(TemporalScope::workingDays('12:00', '16:01')));
    }

    #[Test]
    public function a_scope_is_available_on_its_days_from_its_start_to_its_end(): void
    {
        $hours = TemporalScope::workingDays('08:00', '16:00');

        self::assertTrue($hours->isAvailable(TemporalScope::MONDAY, '08:00'));
        self::assertTrue($hours->isAvailable(TemporalScope::MONDAY, '16:00'));
        self::assertFalse($hours->isAvailable(TemporalScope::MONDAY, '16:01'));
        self::assertFalse($hours->isAvailable(TemporalScope::SATURDAY, '00:00'));
        self::assertFalse($hours->isAvailable(TemporalScope::SATURDAY, '12:00'));
    }
}
