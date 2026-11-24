<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\RoleValidation;

use ByDomain\ArchIM\Ordering\PublishedLanguage\Fulfillment\RoleValidationPolicy;
use ByDomain\ArchIM\Ordering\PublishedLanguage\RoleInOrder;

/** General line-level rules of the Ordering archetype (ORDERER, EXECUTOR and PAYER only at order level); a process may register them. */
final class OrderLineLevelRolePolicy implements RoleValidationPolicy
{
    use RoleCountHelper;

    public function validate(array $parties): void
    {
        $counts = $this->countByRole($parties);

        $ordererCount = $counts[RoleInOrder::ORDERER] ?? 0;
        if ($ordererCount > 0) {
            throw new \DomainException("ORDERER role is only allowed at order level, found: {$ordererCount} at line level");
        }

        $executorCount = $counts[RoleInOrder::EXECUTOR] ?? 0;
        if ($executorCount > 0) {
            throw new \DomainException("EXECUTOR role is only allowed at order level, found: {$executorCount} at line level");
        }

        $payerCount = $counts[RoleInOrder::PAYER] ?? 0;
        if ($payerCount > 0) {
            throw new \DomainException("PAYER role is only allowed at order level, found: {$payerCount} at line level");
        }
    }
}
