<?php

declare(strict_types=1);

namespace ArchIM\Party\Roles;

final class TestCompany extends RoleName
{
    final public const string NAME = 'test-company';

    public function __toString(): string
    {
        return self::NAME;
    }
}
