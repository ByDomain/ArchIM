<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Product\Feature\FeatureValueType;
use ByDomain\ArchIM\Product\Feature\ProductFeatureType;
use ByDomain\ArchIM\Quantity\Unit;
use PHPUnit\Framework\TestCase;

class PackageTypeTest extends TestCase
{
    private ProductType $penDefinition;
    private ProductType $refillDefinition;

    protected function setUp(): void
    {
        $this->penDefinition = new ProductBuilder(
            UuidProductIdentifier::random(),
            ProductName::of('Pen P-100'),
            ProductDescription::empty(),
        )
            ->asProductType(Unit::pieces(), ProductTrackingStrategy::INDIVIDUALLY_TRACKED)
            ->withMandatoryFeature(ProductFeatureType::unconstrained('report-file', FeatureValueType::TEXT))
            ->withMandatoryFeature(ProductFeatureType::unconstrained('moduleId', FeatureValueType::TEXT))
            ->build()
        ;

        $this->refillDefinition = new ProductBuilder(
            UuidProductIdentifier::random(),
            ProductName::of('Refill R-7'),
            ProductDescription::empty(),
        )
            ->asProductType(Unit::pieces(), ProductTrackingStrategy::INDIVIDUALLY_TRACKED)
            ->withMandatoryFeature(ProductFeatureType::unconstrained('ink-colour', FeatureValueType::TEXT))
            ->withMandatoryFeature(ProductFeatureType::unconstrained('moduleId', FeatureValueType::TEXT))
            ->build()
        ;
    }

    public function test_should_create_package_definition_with_required_product(): void
    {
        $penWithRefillPackage = new ProductBuilder(
            UuidProductIdentifier::random(),
            ProductName::of('Pen with spare refill'),
            ProductDescription::empty(),
        )
            ->asPackageType()
            ->withRequiredChoice('pen', $this->penDefinition->id())
            ->withOptionalChoice('refill', $this->refillDefinition->id())
            ->build()
        ;

        $this->assertCount(2, $penWithRefillPackage->structure()->selectionRules());
    }
}
