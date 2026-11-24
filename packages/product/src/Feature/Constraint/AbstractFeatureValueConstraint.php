<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature\Constraint;

/**
 * Provides default implementations for toString() and fromString().
 */
abstract class AbstractFeatureValueConstraint implements FeatureValueConstraint
{
    public function toString(mixed $value): string
    {
        return $this->valueType()->castTo($value);
    }

    public function fromString(string $value): mixed
    {
        $casted = $this->valueType()->castFrom($value);
        if (!$this->isValid($casted)) {
            throw new \InvalidArgumentException(
                sprintf("Invalid value: '%s'. Expected: %s", $value, $this->desc()),
            );
        }

        return $casted;
    }
}
