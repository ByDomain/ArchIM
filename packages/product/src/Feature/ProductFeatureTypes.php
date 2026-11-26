<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature;

/**
 * Container for all feature type definitions of a ProductType.
 */
final readonly class ProductFeatureTypes
{
    /** @var array<string, ProductFeatureTypeDefinition> */
    private array $features;

    /** @param ProductFeatureTypeDefinition[] $definitions */
    public function __construct(array $definitions)
    {
        $map = [];
        foreach ($definitions as $def) {
            $map[$def->featureType()->name()] = $def;
        }
        $this->features = $map;
    }

    public function __toString(): string
    {
        return sprintf(
            'ProductFeatureTypes{mandatory=%d, optional=%d}',
            count($this->mandatoryFeatures()),
            count($this->optionalFeatures()),
        );
    }

    public static function empty(): self
    {
        return new self([]);
    }

    public static function of(ProductFeatureTypeDefinition ...$definitions): self
    {
        return new self($definitions);
    }

    public function get(string $featureName): ?ProductFeatureTypeDefinition
    {
        return $this->features[$featureName] ?? null;
    }

    public function getFeatureType(string $featureName): ?ProductFeatureType
    {
        return $this->get($featureName)?->featureType();
    }

    public function has(string $featureName): bool
    {
        return array_key_exists($featureName, $this->features);
    }

    public function isMandatory(string $featureName): bool
    {
        return $this->get($featureName)?->isMandatory() ?? false;
    }

    /** @return ProductFeatureType[] */
    public function mandatoryFeatures(): array
    {
        return array_values(
            array_map(
                static fn(ProductFeatureTypeDefinition $d) => $d->featureType(),
                array_filter($this->features, static fn(ProductFeatureTypeDefinition $d) => $d->isMandatory()),
            ),
        );
    }

    /** @return ProductFeatureType[] */
    public function optionalFeatures(): array
    {
        return array_values(
            array_map(
                static fn(ProductFeatureTypeDefinition $d) => $d->featureType(),
                array_filter($this->features, static fn(ProductFeatureTypeDefinition $d) => $d->isOptional()),
            ),
        );
    }

    /** @return list<ProductFeatureTypeDefinition> in the order they were defined */
    public function definitions(): array
    {
        return array_values($this->features);
    }

    /** @return ProductFeatureType[] */
    public function allFeatures(): array
    {
        return array_values(
            array_map(
                static fn(ProductFeatureTypeDefinition $d) => $d->featureType(),
                $this->features,
            ),
        );
    }

    public function size(): int
    {
        return count($this->features);
    }

    public function isEmpty(): bool
    {
        return empty($this->features);
    }
}
