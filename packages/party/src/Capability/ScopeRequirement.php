<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability;

use Assert\Assertion;
use ByDomain\ArchIM\Party\Capability\OperatingScope\OperatingScope;

/**
 * Represents a requirement for a specific scope within a capability requirement.
 */
final readonly class ScopeRequirement
{
    public function __construct(
        public string $scopeType,
        public OperatingScope $requiredScope,
    ) {
        Assertion::notEmpty(trim($scopeType), 'Scope type cannot be blank');
        Assertion::same(
            $scopeType,
            $requiredScope->scopeType(),
            'ScopeRequirement.scopeType must match requiredScope->scopeType()',
        );
    }
}
