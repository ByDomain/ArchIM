<?php

declare(strict_types=1);

namespace ArchIM\Party\Roles;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class RoleNameRegistryTest extends TestCase
{
    /**
     * @param class-string<RoleName> $expectedClass
     */
    #[Test]
    #[DataProvider('knownRoles')]
    public function should_resolve_known_role_name_to_expected_class(string $value, string $expectedClass): void
    {
        $roleName = RoleNameRegistry::from($value);

        self::assertInstanceOf($expectedClass, $roleName);
        self::assertSame($value, (string) $roleName);
    }

    #[Test]
    #[DataProvider('knownRoles')]
    public function should_round_trip_role_through_converter(string $value, string $expectedClass): void
    {
        $role = Role::of($value);

        self::assertInstanceOf($expectedClass, $role->name);
        self::assertSame($value, (string) $role);
    }

    public static function knownRoles(): \Generator
    {
        yield 'active' => ['active', Active::class];
        yield 'client' => ['client', Client::class];
        yield 'head-office' => ['head-office', HeadOffice::class];
        yield 'removed' => ['removed', Removed::class];
        yield 'subsidiary' => ['subsidiary', Subsidiary::class];
        yield 'suspended' => ['suspended', Suspended::class];
        yield 'test-company' => ['test-company', TestCompany::class];
    }

    #[Test]
    public function knows_the_names_of_its_roles(): void
    {
        self::assertSame(array_keys(iterator_to_array(self::knownRoles())), RoleNameRegistry::names());
    }

    #[Test]
    public function should_throw_for_unknown_role_name(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown role name: unknown-role');

        RoleNameRegistry::from('unknown-role');
    }
}
