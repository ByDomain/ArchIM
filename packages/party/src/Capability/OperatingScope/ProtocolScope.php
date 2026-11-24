<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use Assert\Assertion;

final readonly class ProtocolScope implements OperatingScope
{
    /** @param string[] $protocols */
    public function __construct(public array $protocols)
    {
        Assertion::notEmpty($protocols, 'Protocols cannot be empty');
        Assertion::allString($protocols, 'Protocols must all be strings');
    }

    public static function of(string ...$protocols): self
    {
        return new self($protocols);
    }

    public function scopeType(): string
    {
        return 'PROTOCOL';
    }

    public function satisfies(OperatingScope $requirement): bool
    {
        if (!$requirement instanceof self) {
            return false;
        }

        foreach ($requirement->protocols as $protocol) {
            if (!in_array($protocol, $this->protocols, true)) {
                return false;
            }
        }

        return true;
    }

    public function equals(OperatingScope $other): bool
    {
        return $other instanceof self && $this->protocols === $other->protocols;
    }

    public function supports(string $protocol): bool
    {
        return in_array($protocol, $this->protocols, true);
    }
}
