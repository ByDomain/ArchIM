<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Roles;

final class Client extends RoleName
{
    final public const string NAME = 'client';

    public function __toString(): string
    {
        return self::NAME;
    }
}
