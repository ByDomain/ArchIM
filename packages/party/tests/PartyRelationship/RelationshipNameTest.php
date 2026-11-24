<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PartyRelationship;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class RelationshipNameTest extends TestCase
{
    #[Test]
    public function should_return_value_as_string(): void
    {
        $name = RelationshipName::of('customer-of');

        $this->assertSame('customer-of', (string) $name);
    }

    #[Test]
    public function should_throw_when_name_is_empty(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RelationshipName('');
    }

    #[Test]
    public function should_throw_when_name_is_whitespace_only(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RelationshipName('   ');
    }

    #[Test]
    public function two_names_with_same_value_should_be_equal(): void
    {
        $this->assertTrue(RelationshipName::of('partner')->equals(RelationshipName::of('partner')));
    }

    #[Test]
    public function two_names_with_different_values_should_not_be_equal(): void
    {
        $this->assertFalse(RelationshipName::of('customer-of')->equals(RelationshipName::of('partner')));
    }

    #[Test]
    public function implements_stringable(): void
    {
        $this->assertInstanceOf(\Stringable::class, RelationshipName::of('customer-of'));
    }
}
