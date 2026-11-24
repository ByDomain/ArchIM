<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address;

use Assert\Assertion;

final readonly class EmailAddressDetails implements AddressDetails
{
    public function __construct(public string $email)
    {
        Assertion::notEmpty($email, 'Email address cannot be null or empty');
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

    public function equals(AddressDetails $other): bool
    {
        return $other instanceof self && $this->email === $other->email;
    }
}
