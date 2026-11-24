<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use ByDomain\ArchIM\Validity;

class TemporalTechnologyScope implements OperatingScope
{
    public function __construct(public string $techScopeId, public Validity $validity) {}

    public static function of(string $techScopeId, Validity $validity): self
    {
        return new self($techScopeId, $validity);
    }

    public function scopeType(): string
    {
        return 'TEMPORAL_TECHNOLOGY';
    }

    public function satisfies(OperatingScope $requirement): bool
    {
        if (!$requirement instanceof self) {
            return false;
        }

        return $this->techScopeId === $requirement->techScopeId && $this->validity->contains($requirement->validity);
    }

    public function equals(OperatingScope $other): bool
    {
        return $other instanceof self && $this->techScopeId === $other->techScopeId && $this->validity->equals($other->validity);
    }
}
