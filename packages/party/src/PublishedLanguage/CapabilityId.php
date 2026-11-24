<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PublishedLanguage;

use Assert\Assertion;
use Ramsey\Uuid\Uuid;

final readonly class CapabilityId
{
    public function __construct(public string $value)
    {
        Assertion::notEmpty(trim($value), 'CapabilityId cannot be blank');
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public static function random(): self
    {
        return new self(Uuid::uuid4()->toString());
    }

    public static function of(string $value): self
    {
        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
