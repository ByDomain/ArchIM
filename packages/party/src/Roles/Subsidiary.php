<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Roles;

final class Subsidiary extends RoleName
{
    final public const string NAME = 'subsidiary';

    public function __toString(): string
    {
        return self::NAME;
    }
}
