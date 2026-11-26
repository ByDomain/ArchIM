<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Applicability;

final class LessThanConstraint extends ApplicabilityConstraint
{
    public function __construct(
        private readonly string $parameterName,
        private readonly int $threshold,
    ) {}

    public function isSatisfiedBy(ApplicabilityContext $context): bool
    {
        $value = $context->get($this->parameterName);
        if (!is_numeric($value)) {
            return false;
        }

        return $this->threshold > (int) $value;
    }

    public function toConfig(): array
    {
        return ['type' => 'lessThan', 'parameter' => $this->parameterName, 'threshold' => $this->threshold];
    }
}
