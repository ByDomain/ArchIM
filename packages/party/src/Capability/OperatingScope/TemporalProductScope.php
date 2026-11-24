<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

use ByDomain\ArchIM\Validity;

class TemporalProductScope implements OperatingScope
{
    public function __construct(public string $scopeId, public Validity $validity) {}

    public static function of(string $scopeId, Validity $validity): self
    {
        return new self($scopeId, $validity);
    }

    public function scopeType(): string
    {
        return 'TEMPORAL_PRODUCT';
    }

    public function satisfies(OperatingScope $requirement): bool
    {
        if (!$requirement instanceof self) {
            return false;
        }

        return $this->scopeId === $requirement->scopeId && $this->validity->contains($requirement->validity);
    }

    public function equals(OperatingScope $other): bool
    {
        return $other instanceof self && $this->scopeId === $other->scopeId && $this->validity->equals($other->validity);
    }
}
