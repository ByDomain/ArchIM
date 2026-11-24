<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Quantity;

use Assert\Assertion;

/**
 * Unit of measurement for quantities.
 * Examples: kg, l, pcs, m3, m2, hours.
 */
final readonly class Unit implements \Stringable
{
    public function __construct(
        public string $symbol,
        public string $name,
    ) {
        Assertion::notBlank($symbol, 'Unit symbol cannot be blank');
        Assertion::notBlank($name, 'Unit name cannot be blank');
    }

    public static function of(string $symbol, string $name): self
    {
        return new self($symbol, $name);
    }

    public static function pieces(): self
    {
        return new self('pcs', 'pieces');
    }

    public static function kilograms(): self
    {
        return new self('kg', 'kilograms');
    }

    public static function liters(): self
    {
        return new self('l', 'liters');
    }

    public static function meters(): self
    {
        return new self('m', 'meters');
    }

    public static function squareMeters(): self
    {
        return new self('m²', 'square meters');
    }

    public static function cubicMeters(): self
    {
        return new self('m³', 'cubic meters');
    }

    public static function hours(): self
    {
        return new self('h', 'hours');
    }

    public static function minutes(): self
    {
        return new self('min', 'minutes');
    }

    public static function packages(): self
    {
        return new self('pkg', 'packages');
    }

    public function equals(self $other): bool
    {
        return $this->symbol === $other->symbol && $this->name === $other->name;
    }

    public function __toString(): string
    {
        return $this->symbol;
    }
}
