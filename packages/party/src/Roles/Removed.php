<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Roles;

final class Removed extends RoleName
{
    final public const string NAME = 'removed';

    public function __toString(): string
    {
        return self::NAME;
    }
}
