<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\Roles\Role;
use Ecotone\Messaging\Attribute\Converter;

final class RoleConverter
{
    #[Converter]
    public function convertTo(string $value): Role
    {
        return Role::of($value);
    }

    #[Converter]
    public function convertFrom(Role $role): string
    {
        return (string) $role;
    }
}
