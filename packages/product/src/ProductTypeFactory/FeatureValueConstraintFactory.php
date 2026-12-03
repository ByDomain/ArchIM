<?php

declare(strict_types=1);

namespace ArchIM\Product\ProductTypeFactory;

use ArchIM\Product\Feature\Constraint\AllowedValuesConstraint;
use ArchIM\Product\Feature\Constraint\DateRangeConstraint;
use ArchIM\Product\Feature\Constraint\DecimalRangeConstraint;
use ArchIM\Product\Feature\Constraint\FeatureValueConstraint;
use ArchIM\Product\Feature\Constraint\NumericRangeConstraint;
use ArchIM\Product\Feature\Constraint\RegexConstraint;
use ArchIM\Product\Feature\Constraint\Unconstrained;
use ArchIM\Product\Feature\FeatureValueType;

class FeatureValueConstraintFactory
{
    public function create(array $config): FeatureValueConstraint
    {
        return match ($config['type']) {
            AllowedValuesConstraint::TYPE => new AllowedValuesConstraint($config['allowedValues']),
            DateRangeConstraint::TYPE => new DateRangeConstraint(new \DateTimeImmutable($config['min']), new \DateTimeImmutable($config['max'])),
            DecimalRangeConstraint::TYPE => new DecimalRangeConstraint($config['min'], $config['max']),
            NumericRangeConstraint::TYPE => new NumericRangeConstraint((int) $config['min'], (int) $config['max']),
            RegexConstraint::TYPE => new RegexConstraint($config['pattern']),
            Unconstrained::TYPE => new Unconstrained(FeatureValueType::from($config['valueType'])),
            default => throw new \InvalidArgumentException(
                sprintf("Unknown applicability constraint type '%s'", $config['type']),
            ),
        };
    }
}
