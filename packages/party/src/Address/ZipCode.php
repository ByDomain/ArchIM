<?php

declare(strict_types=1);

namespace ArchIM\Party\Address;

final readonly class ZipCode
{
    public function __construct(public string $value) {}

    public function __toString(): string
    {
        return $this->value;
    }

    public static function of(string $value): self
    {
        return new self($value);
    }

    public function equals(mixed $other): bool
    {
        if (!$other instanceof self) {
            return false;
        }

        return $this->value === $other->value;
    }
}
