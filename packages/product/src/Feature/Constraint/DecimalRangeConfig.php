<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature\Constraint;

use Assert\Assertion;

final readonly class DecimalRangeConfig implements FeatureConstraintConfig
{
    public function __construct(public string $min, public string $max)
    {
        Assertion::notEmpty($min, 'Min must be defined');
        Assertion::notEmpty($max, 'Max must be defined');
    }
}
