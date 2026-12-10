<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability\OperatingScope;

use Assert\Assertion;

final readonly class LocationScope implements OperatingScope
{
    /** @var list<string> each once, in the order first given: a set */
    public array $locations;

    /** @param array<string> $locations */
    public function __construct(array $locations)
    {
        Assertion::notEmpty($locations, 'Locations cannot be empty');
        Assertion::allString($locations, 'Locations must all be strings');
        $this->locations = array_values(array_unique($locations));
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
        return $other instanceof self && SetOf::same($this->locations, $other->locations);
    }

    public function includes(string $location): bool
    {
        return in_array($location, $this->locations, true);
    }

    public function expandWith(string ...$additional): self
    {
        return new self([...$this->locations, ...$additional]);
    }
}
