<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature;

use Assert\Assertion;
use ByDomain\ArchIM\Product\Feature\Constraint\FeatureConstraintConfig;

final readonly class OptionalFeature
{
    public function __construct(
        public string $name,
        public FeatureConstraintConfig $constraint,
    ) {
        Assertion::notEmpty($name, 'Optional Feature name cannot be empty');
    }
}
