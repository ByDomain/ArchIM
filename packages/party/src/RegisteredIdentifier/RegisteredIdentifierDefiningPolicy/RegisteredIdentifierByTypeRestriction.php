<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierDefiningPolicy;

use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierType;

final readonly class RegisteredIdentifierByTypeRestriction
{
    public function __construct(
        public RegisteredIdentifierType $type,
        public int $max,
    ) {}

    public static function infinite(RegisteredIdentifierType $type): self
    {
        return new self($type, PHP_INT_MAX);
    }

    public static function unique(RegisteredIdentifierType $type): self
    {
        return new self($type, 1);
    }

    public static function with(int $max, RegisteredIdentifierType $type): self
    {
        return new self($type, $max);
    }
}
