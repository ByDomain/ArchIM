<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use Assert\Assertion;

final readonly class TechnologyScope implements OperatingScope
{
    /** @param string[] $technologies */
    public function __construct(public array $technologies)
    {
        Assertion::notEmpty($technologies, 'Technologies cannot be empty');
        Assertion::allString($technologies, 'Technologies must all be strings');
    }

    public static function of(string ...$technologies): self
    {
        return new self($technologies);
    }

    public function scopeType(): string
    {
        return 'TECHNOLOGY';
    }

    public function satisfies(OperatingScope $requirement): bool
    {
        if (!$requirement instanceof self) {
            return false;
        }

        return array_all($requirement->technologies, fn($technology) => in_array($technology, $this->technologies, true));
    }

    public function equals(OperatingScope $other): bool
    {
        return $other instanceof self && $this->technologies === $other->technologies;
    }

    public function covers(string $technology): bool
    {
        return in_array($technology, $this->technologies, true);
    }
}
