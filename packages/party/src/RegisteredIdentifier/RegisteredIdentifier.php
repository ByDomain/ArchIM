<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\RegisteredIdentifier;

use ByDomain\ArchIM\Validity;

abstract readonly class RegisteredIdentifier implements \Stringable
{
    abstract public static function fromArray(array $value): static;

    abstract public function toArray(): array;

    abstract public function type(): RegisteredIdentifierType;

    abstract public function validity(): Validity;

    public function isCurrentlyValid(): bool
    {
        return $this->validity()->isCurrentlyValid();
    }

    public function isValidAt(\DateTimeImmutable $instant): bool
    {
        return $this->validity()->isValidAt($instant);
    }

    public function isOfType(RegisteredIdentifierType $type): bool
    {
        return $type === $this->type();
    }

}
