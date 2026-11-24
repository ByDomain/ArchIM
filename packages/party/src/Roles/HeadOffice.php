<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Roles;

final class HeadOffice extends RoleName
{
    final public const string NAME = 'head-office';

    public function __toString(): string
    {
        return self::NAME;
    }
}
