<?php

declare(strict_types=1);

namespace ArchIM\Product;

use ArchIM\Product\Applicability\ApplicabilityConstraint;
use ArchIM\Product\Applicability\ApplicabilityContext;

/**
 * Product - component in a composite pattern.
 * Can be either ProductType (leaf - regular product) or PackageType (composite - package of products).
 */
interface Product
{
    public function id(): ProductIdentifier;

    public function name(): ProductName;

    public function description(): ProductDescription;

    public function metadata(): ProductMetadata;

    public function applicabilityConstraint(): ApplicabilityConstraint;

    public function isApplicableFor(ApplicabilityContext $context): bool;
}
