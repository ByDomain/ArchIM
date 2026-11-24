<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Product\Applicability\ApplicabilityConstraint;
use ByDomain\ArchIM\Product\Package\PackageStructure;
use ByDomain\ArchIM\Product\Package\ProductSet;
use ByDomain\ArchIM\Product\Package\SelectionRule;

final class PackageTypeBuilder
{
    /** @var array<string, ProductSet> */
    private array $productSets = [];

    /** @var SelectionRule[] */
    private array $selectionRules = [];
    private ProductTrackingStrategy $trackingStrategy = ProductTrackingStrategy::INDIVIDUALLY_TRACKED;
    private ProductMetadata $metadata;
    private ApplicabilityConstraint $applicabilityConstraint;

    public function __construct(
        private readonly ProductIdentifier $id,
        private readonly ProductName $name,
        private readonly ProductDescription $description,
        ProductMetadata $metadata,
        ApplicabilityConstraint $applicabilityConstraint,
    ) {
        $this->metadata = $metadata;
        $this->applicabilityConstraint = $applicabilityConstraint;
    }

    public function withTrackingStrategy(ProductTrackingStrategy $trackingStrategy): self
    {
        $this->trackingStrategy = $trackingStrategy;

        return $this;
    }

    public function withSingleChoice(string $setName, ProductIdentifier ...$productIds): self
    {
        return $this->withChoice($setName, 1, 1, ...$productIds);
    }

    public function withOptionalChoice(string $setName, ProductIdentifier ...$productIds): self
    {
        return $this->withChoice($setName, 0, 1, ...$productIds);
    }

    public function withRequiredChoice(string $setName, ProductIdentifier ...$productIds): self
    {
        return $this->withChoice($setName, 1, PHP_INT_MAX, ...$productIds);
    }

    public function withChoice(string $setName, int $min, int $max, ProductIdentifier ...$productIds): self
    {
        $set = new ProductSet($setName, $productIds);
        $this->productSets[$setName] = $set;
        $this->selectionRules[] = SelectionRule::isSubsetOf($set, $min, $max);

        return $this;
    }

    public function withProductSet(ProductSet|string $setOrName, ProductIdentifier ...$productIds): self
    {
        if ($setOrName instanceof ProductSet) {
            $this->productSets[$setOrName->name()] = $setOrName;
        } else {
            $set = new ProductSet($setOrName, $productIds);
            $this->productSets[$setOrName] = $set;
        }

        return $this;
    }

    public function withProductSets(ProductSet ...$productSets): self
    {
        foreach ($productSets as $set) {
            $this->productSets[$set->name()] = $set;
        }

        return $this;
    }

    public function withRule(SelectionRule $rule): self
    {
        $this->selectionRules[] = $rule;

        return $this;
    }

    public function getProductSet(string $setName): ?ProductSet
    {
        return $this->productSets[$setName] ?? null;
    }

    public function withApplicabilityConstraint(ApplicabilityConstraint $constraint): self
    {
        $this->applicabilityConstraint = $constraint;

        return $this;
    }

    public function withMetadata(ProductMetadata|string $metadataOrKey, ?string $value = null): self
    {
        if ($metadataOrKey instanceof ProductMetadata) {
            $this->metadata = $metadataOrKey;
        } else {
            $this->metadata = $this->metadata->with($metadataOrKey, $value);
        }

        return $this;
    }

    public function build(): PackageType
    {
        return new PackageType(
            id: $this->id,
            name: $this->name,
            description: $this->description,
            trackingStrategy: $this->trackingStrategy,
            metadata: $this->metadata,
            applicabilityConstraint: $this->applicabilityConstraint,
            structure: new PackageStructure($this->productSets, $this->selectionRules),
        );
    }
}
