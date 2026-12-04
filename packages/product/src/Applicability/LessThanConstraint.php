<?php

declare(strict_types=1);

namespace ArchIM\Product\Applicability;

/** The parameter is a decimal number less than the threshold; any other value does not satisfy it. */
final class LessThanConstraint extends ApplicabilityConstraint
{
    public function __construct(
        private readonly string $parameterName,
        private readonly string $threshold,
    ) {
        DecimalNumber::assert($threshold, 'The threshold of lessThan');
    }

    public function isSatisfiedBy(ApplicabilityContext $context): bool
    {
        $value = $context->get($this->parameterName);

        return DecimalNumber::is($value) && DecimalNumber::compare($value, $this->threshold) === -1;
    }

    public function toConfig(): array
    {
        return ['type' => 'lessThan', 'parameter' => $this->parameterName, 'threshold' => $this->threshold];
    }
}
