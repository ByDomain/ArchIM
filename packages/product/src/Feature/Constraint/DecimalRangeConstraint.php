<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature\Constraint;

use Assert\Assertion;
use ByDomain\ArchIM\Product\Feature\FeatureValueType;

/**
 * Restricts decimal values to a numeric range [min, max].
 * Values are stored as strings (compatible with bcmath).
 */
final class DecimalRangeConstraint extends AbstractFeatureValueConstraint
{
    final public const string TYPE = 'DECIMAL_RANGE';

    public function __construct(
        private readonly string $min,
        private readonly string $max,
    ) {
        Assertion::true(bccomp($min, $max, 10) <= 0, 'min must be less than or equal to max');
    }

    public static function of(string $min, string $max): self
    {
        return new self($min, $max);
    }

    public function valueType(): FeatureValueType
    {
        return FeatureValueType::DECIMAL;
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function isValid(mixed $value): bool
    {
        if (!is_string($value) || !is_numeric($value)) {
            return false;
        }

        return bccomp($value, $this->min, 10) >= 0 && bccomp($value, $this->max, 10) <= 0;
    }

    public function desc(): string
    {
        return sprintf('decimal between %s and %s', $this->min, $this->max);
    }

    public function min(): string
    {
        return $this->min;
    }

    public function max(): string
    {
        return $this->max;
    }
}
