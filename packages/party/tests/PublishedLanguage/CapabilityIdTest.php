<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CapabilityIdTest extends TestCase
{
    #[Test]
    public function should_create_via_of_factory(): void
    {
        $id = CapabilityId::of('some-id');

        self::assertSame('some-id', $id->value);
    }

    #[Test]
    public function should_generate_unique_random_ids(): void
    {
        $first = CapabilityId::random();
        $second = CapabilityId::random();

        self::assertFalse($first->equals($second));
    }

    #[Test]
    public function should_be_castable_to_string(): void
    {
        $id = CapabilityId::of('some-id');

        self::assertSame('some-id', (string) $id);
    }

    #[Test]
    public function should_equal_when_values_match(): void
    {
        self::assertTrue(CapabilityId::of('abc')->equals(CapabilityId::of('abc')));
    }

    #[Test]
    public function should_not_equal_when_values_differ(): void
    {
        self::assertFalse(CapabilityId::of('abc')->equals(CapabilityId::of('xyz')));
    }

    #[Test]
    public function should_throw_when_value_is_blank(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        CapabilityId::of('   ');
    }

    #[Test]
    public function should_throw_when_value_is_empty_string(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        CapabilityId::of('');
    }
}
