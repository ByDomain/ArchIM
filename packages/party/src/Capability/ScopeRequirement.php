<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability;

use ArchIM\Party\Capability\OperatingScope\OperatingScope;
use Assert\Assertion;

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
