<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature\Constraint;

use Assert\Assertion;

final readonly class UnconstrainedConfig implements FeatureConstraintConfig
{
    public function __construct(public string $valueType)
    {
        Assertion::notEmpty($valueType, 'Value type must be defined');
    }
}
