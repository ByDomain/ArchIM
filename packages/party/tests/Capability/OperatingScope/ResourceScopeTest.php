<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ResourceScopeTest extends TestCase
{
    #[Test]
    public function should_expose_scope_type_constant(): void
    {
        self::assertSame('RESOURCE', ResourceScope::of('truck')->scopeType());
    }

    #[Test]
    public function should_throw_when_resources_empty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ResourceScope([]);
    }

    #[Test]
    public function should_satisfy_requirement_when_all_requested_resources_covered(): void
    {
        $owned = ResourceScope::vehicles('truck', 'van', 'bike');
        $required = ResourceScope::vehicles('truck', 'van');

        self::assertTrue($owned->satisfies($required));
    }

    #[Test]
    public function should_not_satisfy_requirement_when_resource_missing(): void
    {
        self::assertFalse(ResourceScope::of('truck')->satisfies(ResourceScope::of('truck', 'van')));
    }

    #[Test]
    public function should_not_satisfy_different_scope_type(): void
    {
        self::assertFalse(ResourceScope::of('truck')->satisfies(ProductScope::of('dairy')));
    }

    #[Test]
    public function should_have_known_resource(): void
    {
        self::assertTrue(ResourceScope::of('truck', 'van')->hasResource('truck'));
        self::assertFalse(ResourceScope::of('truck')->hasResource('van'));
    }

    #[Test]
    public function should_equal_when_resources_match_in_order(): void
    {
        self::assertTrue(ResourceScope::of('truck', 'van')->equals(ResourceScope::of('truck', 'van')));
    }

    #[Test]
    public function should_not_equal_when_resources_differ(): void
    {
        self::assertFalse(ResourceScope::of('truck')->equals(ResourceScope::of('van')));
    }

    #[Test]
    public function should_not_equal_different_scope_type(): void
    {
        self::assertFalse(ResourceScope::of('truck')->equals(ProductScope::of('dairy')));
    }
}
