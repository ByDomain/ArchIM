<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\CapabilityDefiningPolicy;

use ByDomain\ArchIM\Party\Capability\Capability;

final class AlwaysAllowCapabilityDefiningPolicy implements CapabilityDefiningPolicy
{
    public function isCapabilityAdditionAllowedFor(array $capabilities, Capability $capability): bool
    {
        return true;
    }
}
