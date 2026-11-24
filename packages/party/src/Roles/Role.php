<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Roles;

final readonly class Role
{
    public function __construct(public RoleName $name) {}

    public function __toString(): string
    {
        return (string) $this->name;
    }

    public static function of(string $value): self
    {
        return new self(RoleNameRegistry::from($value));
    }

    public function equals(mixed $other): bool
    {
        if (!$other instanceof self) {
            return false;
        }

        return (string) $this->name === (string) $other->name;
    }
}
