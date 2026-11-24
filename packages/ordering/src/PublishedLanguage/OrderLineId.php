<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

final readonly class OrderLineId implements \Stringable
{
    public function __construct(public UuidInterface $value) {}

    public function __toString(): string
    {
        return $this->value->toString();
    }

    public static function of(UuidInterface $value): self
    {
        return new self($value);
    }

    public static function ofString(string $value): self
    {
        return new self(Uuid::fromString($value));
    }

    public static function random(): self
    {
        return new self(Uuid::uuid4());
    }

    public function equals(mixed $other): bool
    {
        return $other instanceof self && $this->value->equals($other->value);
    }
}
