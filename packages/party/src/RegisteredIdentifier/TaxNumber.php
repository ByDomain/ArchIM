<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\RegisteredIdentifier;

use ByDomain\ArchIM\Validity;

final readonly class TaxNumber extends RegisteredIdentifier
{
    public function __construct(private string $value) {}

    public function __toString(): string
    {
        return $this->value;
    }

    public function type(): RegisteredIdentifierType
    {
        return RegisteredIdentifierType::VAT;
    }

    public function validity(): Validity
    {
        return Validity::always();
    }

    public static function fromArray(array $value): static
    {
        return new self($value['value']);
    }

    public function toArray(): array
    {
        return ['value' => $this->value];
    }
}
