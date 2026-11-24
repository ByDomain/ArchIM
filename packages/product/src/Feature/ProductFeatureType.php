<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature;

use Assert\Assertion;
use ByDomain\ArchIM\Product\Feature\Constraint\AllowedValuesConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\DateRangeConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\DecimalRangeConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\FeatureValueConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\NumericRangeConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\RegexConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\Unconstrained;

/**
 * ProductFeatureType represents a type of feature (e.g. color) of a product
 * and defines the constraint on possible values.
 */
final readonly class ProductFeatureType
{
    public function __construct(
        private string $name,
        private FeatureValueConstraint $constraint,
    ) {
        Assertion::notEmpty($name, 'Feature type name cannot be empty');
    }

    public function __toString(): string
    {
        return sprintf("ProductFeatureType{name='%s', constraint=%s}", $this->name, $this->constraint->desc());
    }

    public static function withAllowedValues(string $name, string ...$allowedValues): self
    {
        return new self($name, AllowedValuesConstraint::of(...$allowedValues));
    }

    public static function withNumericRange(string $name, int $min, int $max): self
    {
        return new self($name, new NumericRangeConstraint($min, $max));
    }

    public static function withDecimalRange(string $name, string $min, string $max): self
    {
        return new self($name, DecimalRangeConstraint::of($min, $max));
    }

    public static function withRegex(string $name, string $pattern): self
    {
        return new self($name, new RegexConstraint($pattern));
    }

    public static function withDateRange(string $name, string $from, string $to): self
    {
        return new self($name, DateRangeConstraint::between($from, $to));
    }

    public static function unconstrained(string $name, FeatureValueType $valueType): self
    {
        return new self($name, new Unconstrained($valueType));
    }

    public static function of(string $name, FeatureValueConstraint $constraint): self
    {
        return new self($name, $constraint);
    }

    public function name(): string
    {
        return $this->name;
    }

    public function constraint(): FeatureValueConstraint
    {
        return $this->constraint;
    }

    public function isValidValue(mixed $value): bool
    {
        return $this->constraint->isValid($value);
    }

    public function validateValue(mixed $value): void
    {
        Assertion::notNull($value, 'Feature value must be defined');
        Assertion::true(
            $this->constraint->valueType()->isInstance($value),
            sprintf(
                "Feature '%s' expects type %s but got %s",
                $this->name,
                $this->constraint->valueType()->typeName(),
                get_debug_type($value),
            ),
        );
        Assertion::true(
            $this->isValidValue($value),
            sprintf("Invalid value '%s' for feature '%s'. Expected: %s", $value, $this->name, $this->constraint->desc()),
        );
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }
}
