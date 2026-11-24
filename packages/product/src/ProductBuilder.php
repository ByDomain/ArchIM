<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Product\Applicability\AlwaysTrueConstraint;
use ByDomain\ArchIM\Product\Applicability\ApplicabilityConstraint;
use ByDomain\ArchIM\Quantity\Unit;

/**
 * Builder for creating both ProductType and PackageType with fluent API.
 */
final class ProductBuilder
{
    private ProductMetadata $metadata;
    private ApplicabilityConstraint $applicabilityConstraint;

    public function __construct(
        private readonly ProductIdentifier $id,
        private readonly ProductName $name,
        private readonly ProductDescription $description,
    ) {
        $this->metadata = ProductMetadata::empty();
        $this->applicabilityConstraint = new AlwaysTrueConstraint();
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

    public function withApplicabilityConstraint(ApplicabilityConstraint $constraint): self
    {
        $this->applicabilityConstraint = $constraint;

        return $this;
    }

    public function asProductType(Unit $preferredUnit, ProductTrackingStrategy $trackingStrategy): ProductTypeBuilder
    {
        return new ProductTypeBuilder($this->id, $this->name, $this->description, $this->metadata, $this->applicabilityConstraint, $preferredUnit, $trackingStrategy);
    }

    public function asPackageType(): PackageTypeBuilder
    {
        return new PackageTypeBuilder($this->id, $this->name, $this->description, $this->metadata, $this->applicabilityConstraint);
    }
}
