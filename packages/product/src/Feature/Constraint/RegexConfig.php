<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature\Constraint;

use Assert\Assertion;

final readonly class RegexConfig implements FeatureConstraintConfig
{
    public function __construct(public string $pattern)
    {
        Assertion::notEmpty($pattern, 'Pattern must be defined');
    }
}
