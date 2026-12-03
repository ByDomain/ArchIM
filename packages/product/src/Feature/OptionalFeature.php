<?php

declare(strict_types=1);

namespace ArchIM\Product\Feature;

use ArchIM\Product\Feature\Constraint\FeatureConstraintConfig;
use Assert\Assertion;

final readonly class OptionalFeature
{
    public function __construct(
        public string $name,
        public FeatureConstraintConfig $constraint,
    ) {
        Assertion::notEmpty($name, 'Optional Feature name cannot be empty');
    }
}
