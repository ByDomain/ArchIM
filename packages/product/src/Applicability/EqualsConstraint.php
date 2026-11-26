<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Applicability;

final class EqualsConstraint extends ApplicabilityConstraint
{
    public function __construct(
        private readonly string $parameterName,
        private readonly string $expectedValue,
    ) {}

    public function isSatisfiedBy(ApplicabilityContext $context): bool
    {
        $value = $context->get($this->parameterName);

        return $value !== null && $value === $this->expectedValue;
    }

    public function toConfig(): array
    {
        return ['type' => 'equals', 'parameter' => $this->parameterName, 'value' => $this->expectedValue];
    }
}
