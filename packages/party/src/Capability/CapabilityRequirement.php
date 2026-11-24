<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability;

use Assert\Assertion;

final readonly class CapabilityRequirement
{
    /** @param ScopeRequirement[] $scopeRequirements */
    public function __construct(
        public CapabilityType $requiredType,
        public array $scopeRequirements = [],
    ) {
        Assertion::allIsInstanceOf($scopeRequirements, ScopeRequirement::class, 'scopeRequirements elements should be instance of ' . ScopeRequirement::class);
    }

    public static function requiring(CapabilityType|string $type): CapabilityRequirementBuilder
    {
        $capabilityType = is_string($type) ? CapabilityType::of($type) : $type;

        return new CapabilityRequirementBuilder($capabilityType);
    }
}
