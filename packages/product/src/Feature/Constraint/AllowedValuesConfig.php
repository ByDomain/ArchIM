<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature\Constraint;

use Assert\Assertion;

final readonly class AllowedValuesConfig implements FeatureConstraintConfig
{
    /** @param string[] $allowedValues */
    public function __construct(public array $allowedValues)
    {
        Assertion::notEmpty($allowedValues, 'Allowed values must not be empty');
        Assertion::allString($allowedValues, 'Allowed values must be strings only');
    }
}
