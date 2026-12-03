<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability\CapabilityDefiningPolicy;

use ArchIM\Party\Capability\Capability;

interface CapabilityDefiningPolicy
{
    /**
     * @param Capability[] $capabilities
     */
    public function isCapabilityAdditionAllowedFor(array $capabilities, Capability $capability): bool;
}
