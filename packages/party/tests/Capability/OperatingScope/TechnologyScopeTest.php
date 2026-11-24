<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TechnologyScopeTest extends TestCase
{
    #[Test]
    public function should_expose_scope_type_constant(): void
    {
        self::assertSame('TECHNOLOGY', TechnologyScope::of('freezing')->scopeType());
    }

    #[Test]
    public function should_throw_when_technologies_empty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new TechnologyScope([]);
    }

    #[Test]
    public function should_satisfy_requirement_when_all_requested_technologies_covered(): void
    {
        $owned = TechnologyScope::of('freezing', 'canning', 'pasteurization');
        $required = TechnologyScope::of('freezing', 'canning');

        self::assertTrue($owned->satisfies($required));
    }

    #[Test]
    public function should_not_satisfy_requirement_when_technology_missing(): void
    {
        self::assertFalse(
            TechnologyScope::of('freezing')->satisfies(TechnologyScope::of('freezing', 'canning')),
        );
    }

    #[Test]
    public function should_not_satisfy_different_scope_type(): void
    {
        self::assertFalse(TechnologyScope::of('freezing')->satisfies(ProductScope::of('dairy')));
    }

    #[Test]
    public function should_cover_known_technology(): void
    {
        self::assertTrue(TechnologyScope::of('freezing', 'canning')->covers('freezing'));
        self::assertFalse(TechnologyScope::of('freezing')->covers('canning'));
    }

    #[Test]
    public function should_equal_when_technologies_match_in_order(): void
    {
        self::assertTrue(TechnologyScope::of('freezing', 'canning')->equals(TechnologyScope::of('freezing', 'canning')));
    }

    #[Test]
    public function should_not_equal_when_technologies_differ(): void
    {
        self::assertFalse(TechnologyScope::of('freezing')->equals(TechnologyScope::of('canning')));
    }

    #[Test]
    public function should_not_equal_different_scope_type(): void
    {
        self::assertFalse(TechnologyScope::of('freezing')->equals(ProductScope::of('dairy')));
    }
}
