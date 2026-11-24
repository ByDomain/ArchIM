<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Product\Applicability\AlwaysTrueConstraint;
use ByDomain\ArchIM\Product\Applicability\ApplicabilityConstraint;
use ByDomain\ArchIM\Product\Applicability\ApplicabilityContext;
use ByDomain\ArchIM\Product\Feature\ProductFeatureTypes;
use ByDomain\ArchIM\Quantity\Unit;

/**
 * ProductType represents a type/definition of a product (not a specific instance).
 * This is a leaf in the composite pattern - a regular product (not a package).
 */
final readonly class ProductType implements Product
{
    public function __construct(
        private ProductIdentifier $id,
        private ProductName $name,
        private ProductDescription $description,
        private Unit $preferredUnit,
        private ProductTrackingStrategy $trackingStrategy,
        private ProductFeatureTypes $featureTypes,
        private ProductMetadata $metadata,
        private ApplicabilityConstraint $applicabilityConstraint,
    ) {}

    public function __toString(): string
    {
        return sprintf(
            'ProductType{id=%s, name=%s, unit=%s, tracking=%s, features=%s}',
            $this->id,
            $this->name,
            $this->preferredUnit,
            $this->trackingStrategy->name,
            $this->featureTypes,
        );
    }

    public static function define(ProductIdentifier $id, ProductName $name, ProductDescription $description): self
    {
        return new self($id, $name, $description, Unit::pieces(), ProductTrackingStrategy::IDENTICAL, ProductFeatureTypes::empty(), ProductMetadata::empty(), new AlwaysTrueConstraint());
    }

    public static function unique(ProductIdentifier $id, ProductName $name, ProductDescription $description): self
    {
        return new self($id, $name, $description, Unit::pieces(), ProductTrackingStrategy::UNIQUE, ProductFeatureTypes::empty(), ProductMetadata::empty(), new AlwaysTrueConstraint());
    }

    public static function individuallyTracked(ProductIdentifier $id, ProductName $name, ProductDescription $description, Unit $preferredUnit): self
    {
        return new self($id, $name, $description, $preferredUnit, ProductTrackingStrategy::INDIVIDUALLY_TRACKED, ProductFeatureTypes::empty(), ProductMetadata::empty(), new AlwaysTrueConstraint());
    }

    public static function batchTracked(ProductIdentifier $id, ProductName $name, ProductDescription $description, Unit $preferredUnit): self
    {
        return new self($id, $name, $description, $preferredUnit, ProductTrackingStrategy::BATCH_TRACKED, ProductFeatureTypes::empty(), ProductMetadata::empty(), new AlwaysTrueConstraint());
    }

    public static function individuallyAndBatchTracked(ProductIdentifier $id, ProductName $name, ProductDescription $description, Unit $preferredUnit): self
    {
        return new self($id, $name, $description, $preferredUnit, ProductTrackingStrategy::INDIVIDUALLY_AND_BATCH_TRACKED, ProductFeatureTypes::empty(), ProductMetadata::empty(), new AlwaysTrueConstraint());
    }

    public static function identical(ProductIdentifier $id, ProductName $name, ProductDescription $description, Unit $preferredUnit): self
    {
        return new self($id, $name, $description, $preferredUnit, ProductTrackingStrategy::IDENTICAL, ProductFeatureTypes::empty(), ProductMetadata::empty(), new AlwaysTrueConstraint());
    }

    public function id(): ProductIdentifier
    {
        return $this->id;
    }

    public function name(): ProductName
    {
        return $this->name;
    }

    public function description(): ProductDescription
    {
        return $this->description;
    }

    public function preferredUnit(): Unit
    {
        return $this->preferredUnit;
    }

    public function trackingStrategy(): ProductTrackingStrategy
    {
        return $this->trackingStrategy;
    }

    public function featureTypes(): ProductFeatureTypes
    {
        return $this->featureTypes;
    }

    public function metadata(): ProductMetadata
    {
        return $this->metadata;
    }

    public function applicabilityConstraint(): ApplicabilityConstraint
    {
        return $this->applicabilityConstraint;
    }

    public function isApplicableFor(ApplicabilityContext $context): bool
    {
        return $this->applicabilityConstraint->isSatisfiedBy($context);
    }

    public function identifier(): ProductIdentifier
    {
        return $this->id;
    }
}
