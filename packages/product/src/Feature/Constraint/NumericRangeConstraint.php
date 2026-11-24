<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature\Constraint;

use Assert\Assertion;
use ByDomain\ArchIM\Product\Feature\FeatureValueType;

/**
 * Restricts integer values to a numeric range [min, max].
 */
final class NumericRangeConstraint extends AbstractFeatureValueConstraint
{
    final public const string TYPE = 'NUMERIC_RANGE';

    public function __construct(
        private readonly int $min,
        private readonly int $max,
    ) {
        Assertion::lessOrEqualThan($min, $max, 'min must be less than or equal to max');
    }

    public static function between(int $min, int $max): self
    {
        return new self($min, $max);
    }

    public function valueType(): FeatureValueType
    {
        return FeatureValueType::INTEGER;
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function isValid(mixed $value): bool
    {
        return is_int($value) && $value >= $this->min && $value <= $this->max;
    }

    public function desc(): string
    {
        return sprintf('integer between %d and %d', $this->min, $this->max);
    }

    public function min(): int
    {
        return $this->min;
    }

    public function max(): int
    {
        return $this->max;
    }
}
