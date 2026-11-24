<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\RoleValidation;

use ByDomain\ArchIM\Ordering\PublishedLanguage\Fulfillment\RoleValidationPolicy;
use ByDomain\ArchIM\Ordering\PublishedLanguage\RoleInOrder;

/** General order-level rules of the Ordering archetype (one ORDERER, one EXECUTOR, at most one PAYER); a process may register them. */
final class OrderLevelRolePolicy implements RoleValidationPolicy
{
    use RoleCountHelper;

    public function validate(array $parties): void
    {
        $counts = $this->countByRole($parties);

        $ordererCount = $counts[RoleInOrder::ORDERER] ?? 0;
        if ($ordererCount !== 1) {
            throw new \DomainException("ORDERER role must appear exactly once, found: {$ordererCount}");
        }

        $executorCount = $counts[RoleInOrder::EXECUTOR] ?? 0;
        if ($executorCount !== 1) {
            throw new \DomainException("EXECUTOR role must appear exactly once, found: {$executorCount}");
        }

        $payerCount = $counts[RoleInOrder::PAYER] ?? 0;
        if ($payerCount > 1) {
            throw new \DomainException("PAYER role can appear at most once, found: {$payerCount}");
        }

        $deliveryContactCount = $counts[RoleInOrder::DELIVERY_CONTACT] ?? 0;
        if ($deliveryContactCount > 0) {
            throw new \DomainException("DELIVERY_CONTACT role is only allowed at order line level, found: {$deliveryContactCount}");
        }

        $pickupAuthorizedCount = $counts[RoleInOrder::PICKUP_AUTHORIZED] ?? 0;
        if ($pickupAuthorizedCount > 0) {
            throw new \DomainException("PICKUP_AUTHORIZED role is only allowed at order line level, found: {$pickupAuthorizedCount}");
        }
    }
}
