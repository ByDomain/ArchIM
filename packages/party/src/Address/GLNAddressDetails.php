<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address;

use ByDomain\ArchIM\GlobalLocationNumber;

final readonly class GLNAddressDetails implements AddressDetails
{
    public function __construct(public GlobalLocationNumber $gln) {}

    public function __toString(): string
    {
        return (string) $this->gln;
    }

    public static function of(GlobalLocationNumber $gln): self
    {
        return new self($gln);
    }

    public function equals(AddressDetails $other): bool
    {
        if (!$other instanceof self) {
            return false;
        }

        return (string) $this->gln === (string) $other->gln;
    }
}
