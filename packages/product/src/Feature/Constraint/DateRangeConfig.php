<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature\Constraint;

use Assert\Assertion;

final readonly class DateRangeConfig implements FeatureConstraintConfig
{
    public function __construct(public string $from, public string $to)
    {
        Assertion::notEmpty($from, 'From date must be defined');
        Assertion::notEmpty($to, 'To date must be defined');
    }
}
