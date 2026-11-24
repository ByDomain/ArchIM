<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature\Constraint;

use ByDomain\ArchIM\Product\Feature\FeatureValueType;

/**
 * Defines constraints on product feature values.
 */
interface FeatureValueConstraint
{
    public function valueType(): FeatureValueType;

    /** Returns the constraint type identifier, e.g. "ALLOWED_VALUES", "NUMERIC_RANGE" */
    public function type(): string;

    /** Validates whether the given value satisfies this constraint. */
    public function isValid(mixed $value): bool;

    /** Returns a human-readable description of this constraint. */
    public function desc(): string;

    /** Converts the object to its string representation for persistence. */
    public function toString(mixed $value): string;

    /** Converts a string representation to the object, applying validation. */
    public function fromString(string $value): mixed;
}
