<?php

declare(strict_types=1);

namespace ArchIM\Party\Address;

use Assert\Assertion;

/**
 * A Global Location Number: the thirteen digits a party is reached at; its validity is the address's.
 */
final readonly class GLNAddressDetails implements AddressDetails
{
    public function __construct(public string $gln)
    {
        Assertion::length($this->gln, 13, 'Global Location Number must be a 13 characters long');
        Assertion::digit($this->gln, 'Global Location Number must be a digit');
    }

    public function __toString(): string
    {
        return $this->gln;
    }

    public static function of(string $gln): self
    {
        return new self($gln);
    }

    public function equals(AddressDetails $other): bool
    {
        if (!$other instanceof self) {
            return false;
        }

        return $this->gln === $other->gln;
    }
}
