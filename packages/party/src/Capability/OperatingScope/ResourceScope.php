<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability\OperatingScope;

use Assert\Assertion;

final readonly class ResourceScope implements OperatingScope
{
    /** @var list<string> each once, in the order first given: a set */
    public array $resources;

    /** @param array<string> $resources */
    public function __construct(array $resources)
    {
        Assertion::notEmpty($resources, 'Resources cannot be empty');
        Assertion::allString($resources, 'Resources must all be strings');
        $this->resources = array_values(array_unique($resources));
    }

    public static function of(string ...$resources): self
    {
        return new self($resources);
    }

    public static function vehicles(string ...$vehicles): self
    {
        return self::of(...$vehicles);
    }

    public function scopeType(): string
    {
        return 'RESOURCE';
    }

    public function satisfies(OperatingScope $requirement): bool
    {
        if (!$requirement instanceof self) {
            return false;
        }

        foreach ($requirement->resources as $resource) {
            if (!in_array($resource, $this->resources, true)) {
                return false;
            }
        }

        return true;
    }

    public function equals(OperatingScope $other): bool
    {
        return $other instanceof self && SetOf::same($this->resources, $other->resources);
    }

    public function hasResource(string $resource): bool
    {
        return in_array($resource, $this->resources, true);
    }
}
