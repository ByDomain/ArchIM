<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Roles;

/**
 * @phpstan-consistent-constructor
 */
abstract class RoleName implements \Stringable
{
    public static function asRole(): Role
    {
        return Role::of((string) new static());
    }
}
