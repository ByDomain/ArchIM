<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Product\Applicability\AlwaysTrueConstraint;
use ByDomain\ArchIM\Product\Applicability\ApplicabilityConstraint;
use ByDomain\ArchIM\Product\Applicability\ApplicabilityContext;
use ByDomain\ArchIM\Product\Package\PackageStructure;
use ByDomain\ArchIM\Product\Package\PackageValidationResult;
use ByDomain\ArchIM\Product\Package\SelectedProduct;

/**
 * PackageType represents a product composed of other products.
 * This is the composite in the composite pattern.
 */
final readonly class PackageType implements Product
{
    public function __construct(
        private ProductIdentifier $id,
        private ProductName $name,
        private ProductDescription $description,
        private ProductTrackingStrategy $trackingStrategy,
        private ProductMetadata $metadata,
        private ApplicabilityConstraint $applicabilityConstraint,
        private PackageStructure $structure,
    ) {}

    public function __toString(): string
    {
        return sprintf(
            'PackageType{id=%s, name=%s, tracking=%s, structure=%s}',
            $this->id,
            $this->name,
            $this->trackingStrategy->name,
            $this->structure,
        );
    }

    public static function define(ProductIdentifier $id, ProductName $name, ProductDescription $description, PackageStructure $structure): self
    {
        return new self($id, $name, $description, ProductTrackingStrategy::INDIVIDUALLY_TRACKED, ProductMetadata::empty(), new AlwaysTrueConstraint(), $structure);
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

    public function metadata(): ProductMetadata
    {
        return $this->metadata;
    }

    public function applicabilityConstraint(): ApplicabilityConstraint
    {
        return $this->applicabilityConstraint;
    }

    public function trackingStrategy(): ProductTrackingStrategy
    {
        return $this->trackingStrategy;
    }

    public function structure(): PackageStructure
    {
        return $this->structure;
    }

    public function isApplicableFor(ApplicabilityContext $context): bool
    {
        return $this->applicabilityConstraint->isSatisfiedBy($context);
    }

    /** @param SelectedProduct[] $selection */
    public function validateSelection(array $selection): PackageValidationResult
    {
        return $this->structure->validate($selection);
    }
}
