<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

readonly class TextualProductIdentifier implements ProductIdentifier
{
    final public const string TYPE = 'TEXT';

    public function __construct(public string $value) {}

    public function __toString(): string
    {
        return $this->value;
    }

    public static function of(string $value): self
    {
        return new self($value);
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
