<?php

declare(strict_types=1);

namespace ArchIM\Product\Feature;

use ArchIM\Product\Feature\Constraint\FeatureConstraintConfig;
use Assert\Assertion;

final readonly class MandatoryFeature
{
    public function __construct(
        public string $name,
        public FeatureConstraintConfig $constraint,
    ) {
        Assertion::notEmpty($name, 'Mandatory Feature name cannot be empty');
    }
}
