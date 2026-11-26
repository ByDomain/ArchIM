<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Applicability;

final class InConstraint extends ApplicabilityConstraint
{
    /** @param string[] $allowedValues */
    public function __construct(
        private readonly string $parameterName,
        private readonly array $allowedValues,
    ) {}

    public function isSatisfiedBy(ApplicabilityContext $context): bool
    {
        $value = $context->get($this->parameterName);

        return $value !== null && in_array($value, $this->allowedValues, true);
    }

    public function toConfig(): array
    {
        return ['type' => 'in', 'parameter' => $this->parameterName, 'values' => array_values($this->allowedValues)];
    }
}
