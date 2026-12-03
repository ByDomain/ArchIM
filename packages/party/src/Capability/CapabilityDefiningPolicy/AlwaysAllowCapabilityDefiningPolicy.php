<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability\CapabilityDefiningPolicy;

use ArchIM\Party\Capability\Capability;

final class AlwaysAllowCapabilityDefiningPolicy implements CapabilityDefiningPolicy
{
    public function isCapabilityAdditionAllowedFor(array $capabilities, Capability $capability): bool
    {
        return true;
    }
}
