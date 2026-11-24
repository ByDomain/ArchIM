<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Roles;

final class Active extends RoleName
{
    final public const string NAME = 'active';

    public function __toString(): string
    {
        return self::NAME;
    }
}
