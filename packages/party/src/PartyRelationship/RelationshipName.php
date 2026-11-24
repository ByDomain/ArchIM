<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\PartyRelationship;

use Assert\Assertion;

final readonly class RelationshipName implements \Stringable
{
    public function __construct(public string $value)
    {
        Assertion::notEmpty(trim($value), 'Relationship name cannot be empty');
    }

    public function __toString(): string
    {
        return $this->value;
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
