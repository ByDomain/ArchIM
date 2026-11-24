<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability;

use ByDomain\ArchIM\Party\Capability\OperatingScope\OperatingScope;

final class CapabilityRequirementBuilder
{
    /** @var ScopeRequirement[] */
    private array $scopeRequirements = [];

    public function __construct(private readonly CapabilityType $type) {}

    public function withScope(OperatingScope $requiredScope): self
    {
        $this->scopeRequirements[] = new ScopeRequirement($requiredScope->scopeType(), $requiredScope);

        return $this;
    }

    public function build(): CapabilityRequirement
    {
        return new CapabilityRequirement($this->type, $this->scopeRequirements);
    }
}
