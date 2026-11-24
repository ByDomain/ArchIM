<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\RegisteredIdentifier;

use ByDomain\ArchIM\Validity;

final readonly class TextualRegisteredIdentifier extends RegisteredIdentifier
{
    public function __construct(private string $value, private Validity $validity) {}

    public static function fromArray(array $value): static
    {
        return new self($value['value'], Validity::fromArray($value['validity']));
    }

    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'validity' => $this->validity->toArray(),
        ];
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function type(): RegisteredIdentifierType
    {
        return RegisteredIdentifierType::TEXT;
    }

    public function validity(): Validity
    {
        return $this->validity;
    }
}
