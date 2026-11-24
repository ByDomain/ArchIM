<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature\Constraint;

use ByDomain\ArchIM\Product\Feature\FeatureValueType;

/**
 * No constraints - any value of the specified type is valid.
 */
final class Unconstrained extends AbstractFeatureValueConstraint
{
    final public const string TYPE = 'UNCONSTRAINED';

    public function __construct(private readonly FeatureValueType $featureValueType) {}

    public function valueType(): FeatureValueType
    {
        return $this->featureValueType;
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function isValid(mixed $value): bool
    {
        return $this->featureValueType->isInstance($value);
    }

    public function desc(): string
    {
        return 'any ' . strtolower($this->featureValueType->name);
    }
}
