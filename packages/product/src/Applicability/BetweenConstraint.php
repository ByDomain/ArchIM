<?php

declare(strict_types=1);

namespace ArchIM\Product\Applicability;

/**
 * The parameter is a decimal number from the minimum to the maximum, both included; any other value does not satisfy it,
 * nor does any value a range whose minimum is above its maximum.
 */
final class BetweenConstraint extends ApplicabilityConstraint
{
    public function __construct(
        private readonly string $parameterName,
        private readonly string $min,
        private readonly string $max,
    ) {
        DecimalNumber::assert($min, 'The minimum of between');
        DecimalNumber::assert($max, 'The maximum of between');
    }

    public function isSatisfiedBy(ApplicabilityContext $context): bool
    {
        $value = $context->get($this->parameterName);

        return DecimalNumber::is($value) && DecimalNumber::compare($value, $this->min) >= 0 && DecimalNumber::compare($value, $this->max) <= 0;
    }

    public function toConfig(): array
    {
        return ['type' => 'between', 'parameter' => $this->parameterName, 'min' => $this->min, 'max' => $this->max];
    }
}
