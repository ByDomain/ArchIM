<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Roles;

final class Suspended extends RoleName
{
    final public const string NAME = 'suspended';

    public function __toString(): string
    {
        return self::NAME;
    }
}
