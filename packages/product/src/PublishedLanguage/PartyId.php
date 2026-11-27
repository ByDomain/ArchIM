<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage;

use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;

/**
 * A party as Product knows it: the id of a party registered in Party, taken from Party's public events. Product
 * holds its own identifier and never Party's classes (ADR 0005); names and addresses stay in Party.
 */
final readonly class PartyId implements \Stringable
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

    public function equals(self $other): bool
    {
        return $this->value->equals($other->value);
    }
}
