<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Applicability;

/**
 * Constraint that can be evaluated against ApplicabilityContext.
 * Supports composition via AndConstraint, OrConstraint, NotConstraint.
 */
abstract class ApplicabilityConstraint
{
    abstract public function isSatisfiedBy(ApplicabilityContext $context): bool;

    /**
     * The configuration this constraint is created from by `ApplicabilityConstraintFactory`: the stored and published
     * shape of a definition's applicability.
     *
     * @return array<string, mixed>
     */
    abstract public function toConfig(): array;

    public static function alwaysTrue(): self
    {
        return new AlwaysTrueConstraint();
    }

    public static function equalsTo(string $parameterName, string $expectedValue): self
    {
        return new EqualsConstraint($parameterName, $expectedValue);
    }

    public static function in(string $parameterName, string ...$allowedValues): self
    {
        return new InConstraint($parameterName, $allowedValues);
    }

    public static function greaterThan(string $parameterName, int $threshold): self
    {
        return new GreaterThanConstraint($parameterName, $threshold);
    }

    public static function lessThan(string $parameterName, int $threshold): self
    {
        return new LessThanConstraint($parameterName, $threshold);
    }

    public static function between(string $parameterName, int $min, int $max): self
    {
        return new BetweenConstraint($parameterName, $min, $max);
    }

    public static function and(self ...$constraints): self
    {
        return new AndConstraint($constraints);
    }

    public static function or(self ...$constraints): self
    {
        return new OrConstraint($constraints);
    }

    public static function not(self $constraint): self
    {
        return new NotConstraint($constraint);
    }
}
