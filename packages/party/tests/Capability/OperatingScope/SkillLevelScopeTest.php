<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SkillLevelScopeTest extends TestCase
{
    #[Test]
    public function should_expose_scope_type_constant(): void
    {
        self::assertSame('SKILL_LEVEL', SkillLevelScope::junior()->scopeType());
    }

    #[Test]
    public function should_throw_when_level_blank(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SkillLevelScope('   ', 1);
    }

    #[Test]
    public function should_throw_when_rank_not_positive(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new SkillLevelScope('Custom', 0);
    }

    #[Test]
    public function should_create_known_levels_with_ascending_ranks(): void
    {
        self::assertSame(1, SkillLevelScope::junior()->rank);
        self::assertSame(2, SkillLevelScope::mid()->rank);
        self::assertSame(3, SkillLevelScope::senior()->rank);
        self::assertSame(4, SkillLevelScope::expert()->rank);
    }

    #[Test]
    public function should_resolve_aliases_via_of_factory(): void
    {
        self::assertSame(4, SkillLevelScope::of('advanced')->rank);
        self::assertSame(4, SkillLevelScope::of('EXPERT')->rank);
        self::assertSame(1, SkillLevelScope::of('Custom')->rank);
    }

    #[Test]
    public function should_satisfy_lower_rank_requirement(): void
    {
        self::assertTrue(SkillLevelScope::senior()->satisfies(SkillLevelScope::junior()));
        self::assertTrue(SkillLevelScope::senior()->satisfies(SkillLevelScope::senior()));
    }

    #[Test]
    public function should_not_satisfy_higher_rank_requirement(): void
    {
        self::assertFalse(SkillLevelScope::junior()->satisfies(SkillLevelScope::senior()));
    }

    #[Test]
    public function should_not_satisfy_different_scope_type(): void
    {
        self::assertFalse(SkillLevelScope::senior()->satisfies(ProductScope::of('dairy')));
    }

    #[Test]
    public function should_respect_explicit_rank_in_of_factory(): void
    {
        $scope = SkillLevelScope::of('Custom', 5);

        self::assertSame('Custom', $scope->level);
        self::assertSame(5, $scope->rank);
    }

    #[Test]
    public function should_check_at_least(): void
    {
        self::assertTrue(SkillLevelScope::senior()->isAtLeast(SkillLevelScope::junior()));
        self::assertFalse(SkillLevelScope::junior()->isAtLeast(SkillLevelScope::senior()));
    }

    #[Test]
    public function should_equal_when_level_and_rank_match(): void
    {
        self::assertTrue(SkillLevelScope::senior()->equals(SkillLevelScope::senior()));
    }

    #[Test]
    public function should_not_equal_when_rank_differs(): void
    {
        self::assertFalse(SkillLevelScope::junior()->equals(SkillLevelScope::senior()));
    }

    #[Test]
    public function should_not_equal_different_scope_type(): void
    {
        self::assertFalse(SkillLevelScope::senior()->equals(ProductScope::of('dairy')));
    }
}
