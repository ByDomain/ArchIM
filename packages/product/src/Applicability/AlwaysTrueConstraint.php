<?php

declare(strict_types=1);

namespace ArchIM\Product\Applicability;

final class AlwaysTrueConstraint extends ApplicabilityConstraint
{
    public function isSatisfiedBy(ApplicabilityContext $context): bool
    {
        return true;
    }

    public function toConfig(): array
    {
        return ['type' => 'alwaysTrue'];
    }
}
