<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use Assert\Assertion;

final readonly class ProductName implements \Stringable
{
    public function __construct(public string $value)
    {
        Assertion::notEmpty($value, 'ProductName cannot be empty');
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public static function of(string $value): self
    {
        return new self($value);
    }
}
