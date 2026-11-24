<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

final readonly class ProductDescription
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

    public static function empty(): self
    {
        return new self('');
    }
}
