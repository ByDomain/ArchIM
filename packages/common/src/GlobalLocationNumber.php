<?php

declare(strict_types=1);

namespace ByDomain\ArchIM;

use Assert\Assertion;

final readonly class GlobalLocationNumber implements \Stringable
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
}
