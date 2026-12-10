<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability\OperatingScope;

use Assert\Assertion;

final readonly class TechnologyScope implements OperatingScope
{
    /** @var list<string> each once, in the order first given: a set */
    public array $technologies;

    /** @param array<string> $technologies */
    public function __construct(array $technologies)
    {
        Assertion::notEmpty($technologies, 'Technologies cannot be empty');
        Assertion::allString($technologies, 'Technologies must all be strings');
        $this->technologies = array_values(array_unique($technologies));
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
        return $other instanceof self && SetOf::same($this->technologies, $other->technologies);
    }

    public function covers(string $technology): bool
    {
        return in_array($technology, $this->technologies, true);
    }
}
