<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature\Constraint;

use Assert\Assertion;

final readonly class NumericRangeConfig implements FeatureConstraintConfig
{
    public function __construct(public int $min, public int $max)
    {
        Assertion::lessOrEqualThan($min, $max, 'Min must be less than or equal to max');
    }
}
