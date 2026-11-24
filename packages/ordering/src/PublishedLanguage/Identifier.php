<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Assert\Assertion;

final readonly class Identifier implements \Stringable
{
    final public const string VAT = 'vat';
    final public const string LEGAL_REGISTRATION = 'legalRegistration';

    public function __construct(
        public string $type,
        public string $value,
    ) {
        Assertion::notEmpty($type, 'Identifier type cannot be empty');
        Assertion::notEmpty($value, 'Identifier value cannot be empty');
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public static function of(string $type, string $value): self
    {
        return new self($type, $value);
    }

    public static function fromArray(array $identifier): self
    {
        return new self($identifier['type'], $identifier['value']);
    }

    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'value' => $this->value,
        ];
    }
}
