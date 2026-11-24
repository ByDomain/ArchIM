<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature;

/**
 * Defines a product feature type along with whether it's mandatory or optional.
 */
final readonly class ProductFeatureTypeDefinition
{
    public function __construct(
        private ProductFeatureType $featureType,
        private bool $mandatory,
    ) {}

    public function __toString(): string
    {
        return sprintf('%s(%s)', $this->mandatory ? 'mandatory' : 'optional', $this->featureType->name());
    }

    public static function mandatory(ProductFeatureType $featureType): self
    {
        return new self($featureType, true);
    }

    public static function optional(ProductFeatureType $featureType): self
    {
        return new self($featureType, false);
    }

    public function featureType(): ProductFeatureType
    {
        return $this->featureType;
    }

    public function isMandatory(): bool
    {
        return $this->mandatory;
    }

    public function isOptional(): bool
    {
        return !$this->mandatory;
    }
}
