<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\RoleValidation;

use ByDomain\ArchIM\Ordering\PublishedLanguage\Fulfillment\RoleValidationPolicy;

/** Role policies by process id, registered by the modules that define the processes; any role is allowed otherwise. */
final readonly class RoleValidationPolicyLocator
{
    /**
     * @param array<string, RoleValidationPolicy> $orderLevel
     * @param array<string, RoleValidationPolicy> $lineLevel
     */
    public function __construct(
        private array $orderLevel = [],
        private array $lineLevel = [],
    ) {}

    public function forOrderLevel(string $processId): RoleValidationPolicy
    {
        return $this->orderLevel[$processId] ?? new AlwaysValidRolePolicy();
    }

    public function forOrderLineLevel(string $processId): RoleValidationPolicy
    {
        return $this->lineLevel[$processId] ?? new AlwaysValidRolePolicy();
    }
}
