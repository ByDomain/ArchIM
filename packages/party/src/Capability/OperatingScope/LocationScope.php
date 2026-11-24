<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use Assert\Assertion;

final readonly class LocationScope implements OperatingScope
{
    /** @param string[] $locations */
    public function __construct(public array $locations)
    {
        Assertion::notEmpty($locations, 'Locations cannot be empty');
        Assertion::allString($locations, 'Locations must all be strings');
    }

    public static function of(string ...$locations): self
    {
        return new self($locations);
    }

    /** @param string[] $locations */
    public static function fromArray(array $locations): self
    {
        return new self($locations);
    }

    public function scopeType(): string
    {
        return 'LOCATION';
    }

    public function satisfies(OperatingScope $requirement): bool
    {
        if (!$requirement instanceof self) {
            return false;
        }

        foreach ($requirement->locations as $location) {
            if (!in_array($location, $this->locations, true)) {
                return false;
            }
        }

        return true;
    }

    public function equals(OperatingScope $other): bool
    {
        return $other instanceof self && $this->locations === $other->locations;
    }

    public function includes(string $location): bool
    {
        return in_array($location, $this->locations, true);
    }

    public function expandWith(string ...$additional): self
    {
        return new self(array_values(array_unique(array_merge($this->locations, $additional))));
    }
}
