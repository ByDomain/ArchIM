<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ProtocolScopeTest extends TestCase
{
    #[Test]
    public function should_expose_scope_type_constant(): void
    {
        self::assertSame('PROTOCOL', ProtocolScope::of('ADR')->scopeType());
    }

    #[Test]
    public function should_throw_when_protocols_empty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ProtocolScope([]);
    }

    #[Test]
    public function should_satisfy_requirement_when_all_requested_protocols_covered(): void
    {
        $owned = ProtocolScope::of('ADR', 'ISO9001', 'HACCP');
        $required = ProtocolScope::of('ADR', 'ISO9001');

        self::assertTrue($owned->satisfies($required));
    }

    #[Test]
    public function should_not_satisfy_requirement_when_protocol_missing(): void
    {
        self::assertFalse(ProtocolScope::of('ADR')->satisfies(ProtocolScope::of('ADR', 'HACCP')));
    }

    #[Test]
    public function should_not_satisfy_different_scope_type(): void
    {
        self::assertFalse(ProtocolScope::of('ADR')->satisfies(ProductScope::of('dairy')));
    }

    #[Test]
    public function should_support_known_protocol(): void
    {
        self::assertTrue(ProtocolScope::of('ADR', 'ISO9001')->supports('ADR'));
        self::assertFalse(ProtocolScope::of('ADR')->supports('ISO9001'));
    }

    #[Test]
    public function should_equal_when_protocols_match_in_order(): void
    {
        self::assertTrue(ProtocolScope::of('ADR', 'ISO9001')->equals(ProtocolScope::of('ADR', 'ISO9001')));
    }

    #[Test]
    public function should_not_equal_when_protocols_differ(): void
    {
        self::assertFalse(ProtocolScope::of('ADR')->equals(ProtocolScope::of('ISO9001')));
    }

    #[Test]
    public function should_not_equal_different_scope_type(): void
    {
        self::assertFalse(ProtocolScope::of('ADR')->equals(ProductScope::of('dairy')));
    }
}
