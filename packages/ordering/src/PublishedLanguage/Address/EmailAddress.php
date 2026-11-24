<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Address;

use Assert\Assertion;
use ByDomain\ArchIM\Ordering\PublishedLanguage\Address;

final readonly class EmailAddress implements Address
{
    final public const string TYPE = 'email';

    public function __construct(public string $email)
    {
        Assertion::email($email, 'Invalid email address format: ' . $email);
    }

    public function __toString(): string
    {
        return $this->email;
    }

    public static function of(string $email): self
    {
        return new self($email);
    }

    public static function fromArray(array $address): self
    {
        return new self($address['email']);
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function toArray(): array
    {
        return ['email' => $this->email];
    }
}
