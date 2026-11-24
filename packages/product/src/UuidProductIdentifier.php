<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/**
 * Simple UUID-based ProductIdentifier implementation.
 */
final readonly class UuidProductIdentifier implements ProductIdentifier
{
    final public const string TYPE = 'UUID';

    public function __construct(public UuidInterface $value) {}

    public function __toString(): string
    {
        return $this->value->toString();
    }

    public static function random(): self
    {
        return new self(Uuid::uuid4());
    }

    public static function of(string $value): self
    {
        return new self(Uuid::fromString($value));
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function equals(self $other): bool
    {
        return $this->value->equals($other->value);
    }
}
