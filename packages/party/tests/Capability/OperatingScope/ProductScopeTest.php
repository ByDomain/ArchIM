<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ProductScopeTest extends TestCase
{
    #[Test]
    public function should_expose_scope_type_constant(): void
    {
        self::assertSame('PRODUCT', ProductScope::of('dairy')->scopeType());
    }

    #[Test]
    public function should_throw_when_products_empty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ProductScope([]);
    }

    #[Test]
    public function should_satisfy_requirement_when_all_requested_products_covered(): void
    {
        $owned = ProductScope::of('dairy', 'meat', 'bakery');
        $required = ProductScope::of('dairy', 'meat');

        self::assertTrue($owned->satisfies($required));
    }

    #[Test]
    public function should_not_satisfy_requirement_when_product_missing(): void
    {
        self::assertFalse(ProductScope::of('dairy')->satisfies(ProductScope::of('dairy', 'meat')));
    }

    #[Test]
    public function should_not_satisfy_different_scope_type(): void
    {
        self::assertFalse(ProductScope::of('dairy')->satisfies(LocationScope::of('Warsaw')));
    }

    #[Test]
    public function should_cover_known_product(): void
    {
        self::assertTrue(ProductScope::of('dairy', 'meat')->covers('dairy'));
        self::assertFalse(ProductScope::of('dairy')->covers('meat'));
    }

    #[Test]
    public function should_equal_when_products_match_in_order(): void
    {
        self::assertTrue(ProductScope::of('dairy', 'meat')->equals(ProductScope::of('dairy', 'meat')));
    }

    #[Test]
    public function should_not_equal_when_products_differ(): void
    {
        self::assertFalse(ProductScope::of('dairy')->equals(ProductScope::of('meat')));
    }

    #[Test]
    public function should_not_equal_different_scope_type(): void
    {
        self::assertFalse(ProductScope::of('dairy')->equals(LocationScope::of('Warsaw')));
    }
}
