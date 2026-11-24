<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use ByDomain\ArchIM\Validity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TemporalTechnologyScopeTest extends TestCase
{
    #[Test]
    public function should_expose_scope_type_constant(): void
    {
        self::assertSame('TEMPORAL_TECHNOLOGY', TemporalTechnologyScope::of('tech-1', Validity::always())->scopeType());
    }

    #[Test]
    public function should_satisfy_requirement_when_tech_scope_id_matches_and_validity_contains(): void
    {
        $owned = TemporalTechnologyScope::of('tech-1', Validity::always());
        $required = TemporalTechnologyScope::of(
            'tech-1',
            new Validity(new \DateTimeImmutable('2024-01-01'), new \DateTimeImmutable('2024-12-31')),
        );

        self::assertTrue($owned->satisfies($required));
    }

    #[Test]
    public function should_not_satisfy_requirement_when_tech_scope_id_differs(): void
    {
        $owned = TemporalTechnologyScope::of('tech-1', Validity::always());
        $required = TemporalTechnologyScope::of('tech-2', Validity::always());

        self::assertFalse($owned->satisfies($required));
    }

    #[Test]
    public function should_not_satisfy_requirement_when_validity_does_not_contain(): void
    {
        $narrow = new Validity(new \DateTimeImmutable('2024-06-01'), new \DateTimeImmutable('2024-06-30'));
        $wide = new Validity(new \DateTimeImmutable('2024-01-01'), new \DateTimeImmutable('2024-12-31'));

        $owned = TemporalTechnologyScope::of('tech-1', $narrow);
        $required = TemporalTechnologyScope::of('tech-1', $wide);

        self::assertFalse($owned->satisfies($required));
    }

    #[Test]
    public function should_not_satisfy_different_scope_type(): void
    {
        self::assertFalse(
            TemporalTechnologyScope::of('tech-1', Validity::always())->satisfies(TechnologyScope::of('freezing')),
        );
    }

    #[Test]
    public function should_equal_when_tech_scope_id_and_validity_match(): void
    {
        $validity = new Validity(new \DateTimeImmutable('2024-01-01'), new \DateTimeImmutable('2024-12-31'));

        self::assertTrue(
            TemporalTechnologyScope::of('tech-1', $validity)->equals(TemporalTechnologyScope::of('tech-1', $validity)),
        );
    }

    #[Test]
    public function should_not_equal_when_tech_scope_id_differs(): void
    {
        self::assertFalse(
            TemporalTechnologyScope::of('tech-1', Validity::always())->equals(
                TemporalTechnologyScope::of('tech-2', Validity::always()),
            ),
        );
    }

    #[Test]
    public function should_not_equal_when_validity_differs(): void
    {
        $validityA = new Validity(new \DateTimeImmutable('2024-01-01'), new \DateTimeImmutable('2024-06-30'));
        $validityB = new Validity(new \DateTimeImmutable('2024-01-01'), new \DateTimeImmutable('2024-12-31'));

        self::assertFalse(
            TemporalTechnologyScope::of('tech-1', $validityA)->equals(TemporalTechnologyScope::of('tech-1', $validityB)),
        );
    }

    #[Test]
    public function should_not_equal_different_scope_type(): void
    {
        self::assertFalse(
            TemporalTechnologyScope::of('tech-1', Validity::always())->equals(TechnologyScope::of('freezing')),
        );
    }
}
