<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Product\Applicability\ApplicabilityConstraint;
use ByDomain\ArchIM\Product\Feature\ProductFeatureType;
use ByDomain\ArchIM\Product\Feature\ProductFeatureTypeDefinition;
use ByDomain\ArchIM\Product\Feature\ProductFeatureTypes;
use ByDomain\ArchIM\Quantity\Unit;

final class ProductTypeBuilder
{
    /** @var ProductFeatureTypeDefinition[] */
    private array $featureDefinitions = [];
    private ProductMetadata $metadata;
    private ApplicabilityConstraint $applicabilityConstraint;

    public function __construct(
        private readonly ProductIdentifier $id,
        private readonly ProductName $name,
        private readonly ProductDescription $description,
        ProductMetadata $metadata,
        ApplicabilityConstraint $applicabilityConstraint,
        private readonly Unit $preferredUnit,
        private readonly ProductTrackingStrategy $trackingStrategy,
    ) {
        $this->metadata = $metadata;
        $this->applicabilityConstraint = $applicabilityConstraint;
    }

    public function withMandatoryFeature(ProductFeatureType $featureType): self
    {
        $this->withFeature(ProductFeatureTypeDefinition::mandatory($featureType));

        return $this;
    }

    public function withOptionalFeature(ProductFeatureType $featureType): self
    {
        $this->withFeature(ProductFeatureTypeDefinition::optional($featureType));

        return $this;
    }

    public function withFeature(ProductFeatureTypeDefinition $definition): self
    {
        $this->featureDefinitions[] = $definition;

        return $this;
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

    public function build(): ProductType
    {
        return new ProductType(
            id: $this->id,
            name: $this->name,
            description: $this->description,
            preferredUnit: $this->preferredUnit,
            trackingStrategy: $this->trackingStrategy,
            featureTypes: new ProductFeatureTypes($this->featureDefinitions),
            metadata: $this->metadata,
            applicabilityConstraint: $this->applicabilityConstraint,
        );
    }
}
