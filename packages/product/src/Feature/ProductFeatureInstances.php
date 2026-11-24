<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature;

/**
 * Container for all feature instances of a ProductInstance.
 */
final readonly class ProductFeatureInstances
{
    /** @var array<string, ProductFeatureInstance> */
    private array $features;

    /** @param ProductFeatureInstance[] $instances */
    public function __construct(array $instances)
    {
        $map = [];
        foreach ($instances as $inst) {
            $map[$inst->featureType()->name()] = $inst;
        }
        $this->features = $map;
    }

    public function __toString(): string
    {
        $parts = [];
        foreach ($this->features as $inst) {
            $parts[] = $inst->featureType()->name() . '=' . $inst->value();
        }

        return 'ProductFeatureInstances{' . implode(', ', $parts) . '}';
    }

    public static function empty(): self
    {
        return new self([]);
    }

    public static function of(ProductFeatureInstance ...$instances): self
    {
        return new self($instances);
    }

    public function get(ProductFeatureType|string $featureNameOrType): ?ProductFeatureInstance
    {
        if ($featureNameOrType instanceof ProductFeatureType) {
            foreach ($this->features as $inst) {
                if ($inst->isOfType($featureNameOrType)) {
                    return $inst;
                }
            }

            return null;
        }

        return $this->features[$featureNameOrType] ?? null;
    }

    public function has(ProductFeatureType|string $featureNameOrType): bool
    {
        if ($featureNameOrType instanceof ProductFeatureType) {
            return $this->has($featureNameOrType->name());
        }

        return array_key_exists($featureNameOrType, $this->features);
    }

    /** @return ProductFeatureInstance[] */
    public function all(): array
    {
        return array_values($this->features);
    }

    public function size(): int
    {
        return count($this->features);
    }

    public function isEmpty(): bool
    {
        return empty($this->features);
    }

    public function validateAgainst(ProductFeatureTypes $featureTypes): void
    {
        foreach ($featureTypes->mandatoryFeatures() as $mandatory) {
            if (!$this->has($mandatory->name())) {
                throw new \InvalidArgumentException(
                    sprintf("Mandatory feature '%s' is missing", $mandatory->name()),
                );
            }
        }

        foreach (array_keys($this->features) as $featureName) {
            if (!$featureTypes->has($featureName)) {
                throw new \InvalidArgumentException(
                    sprintf("Feature '%s' is not defined in ProductType", $featureName),
                );
            }
        }
    }
}
