<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use Assert\Assertion;

final readonly class ResourceScope implements OperatingScope
{
    /** @param string[] $resources */
    public function __construct(public array $resources)
    {
        Assertion::notEmpty($resources, 'Resources cannot be empty');
        Assertion::allString($resources, 'Resources must all be strings');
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
        return $other instanceof self && $this->resources === $other->resources;
    }

    public function hasResource(string $resource): bool
    {
        return in_array($resource, $this->resources, true);
    }
}
