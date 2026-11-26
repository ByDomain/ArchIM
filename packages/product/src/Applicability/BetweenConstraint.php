<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Applicability;

final class BetweenConstraint extends ApplicabilityConstraint
{
    public function __construct(
        private readonly string $parameterName,
        private readonly int $min,
        private readonly int $max,
    ) {}

    public function isSatisfiedBy(ApplicabilityContext $context): bool
    {
        $value = $context->get($this->parameterName);
        if (!is_numeric($value)) {
            return false;
        }
        $num = (int) $value;

        return $num >= $this->min && $num <= $this->max;
    }

    public function toConfig(): array
    {
        return ['type' => 'between', 'parameter' => $this->parameterName, 'min' => $this->min, 'max' => $this->max];
    }
}
