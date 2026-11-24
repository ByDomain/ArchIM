<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Roles;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class RoleTest extends TestCase
{
    #[Test]
    public function should_be_equal_to_role_with_same_name(): void
    {
        // given
        $a = $this->makeRole('admin');
        $b = $this->makeRole('admin');

        // expect
        $this->assertTrue($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_to_role_with_different_name(): void
    {
        // given
        $a = $this->makeRole('admin');
        $b = $this->makeRole('viewer');

        // expect
        $this->assertFalse($a->equals($b));
    }

    #[Test]
    public function should_not_be_equal_to_non_role(): void
    {
        // given
        $role = $this->makeRole('admin');

        // expect
        $this->assertFalse($role->equals(new \stdClass()));
        $this->assertFalse($role->equals(null));
        $this->assertFalse($role->equals('admin'));
    }

    #[Test]
    public function should_return_name_as_string(): void
    {
        // given
        $role = $this->makeRole('editor');

        // expect
        $this->assertSame('editor', (string) $role);
    }

    private function makeRole(string $name): Role
    {
        $roleName = new class ($name) extends RoleName {
            public function __construct(private readonly string $value) {}

            public static function from(string $value): self
            {
                return new self($value);
            }

            public function __toString(): string
            {
                return $this->value;
            }
        };

        return new Role($roleName);
    }
}
