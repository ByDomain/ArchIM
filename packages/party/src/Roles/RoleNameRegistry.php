<?php

declare(strict_types=1);

namespace ArchIM\Party\Roles;

final class RoleNameRegistry
{
    /** @var array<string, class-string<RoleName>> */
    private const array MAP = [
        Active::NAME => Active::class,
        Client::NAME => Client::class,
        HeadOffice::NAME => HeadOffice::class,
        Removed::NAME => Removed::class,
        Subsidiary::NAME => Subsidiary::class,
        Suspended::NAME => Suspended::class,
        TestCompany::NAME => TestCompany::class,
    ];

    /** @return list<string> the names of the roles Party knows */
    public static function names(): array
    {
        return array_keys(self::MAP);
    }

    public static function from(string $value): RoleName
    {
        if (!isset(self::MAP[$value])) {
            throw new \InvalidArgumentException(\sprintf('Unknown role name: %s', $value));
        }

        $class = self::MAP[$value];

        return new $class();
    }
}
