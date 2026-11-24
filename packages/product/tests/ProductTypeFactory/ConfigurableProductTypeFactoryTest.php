<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ProductTypeFactory;

use ByDomain\ArchIM\Product\Feature\Constraint\AllowedValuesConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\DateRangeConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\NumericRangeConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\RegexConstraint;
use ByDomain\ArchIM\Product\Fixtures\Resource;
use ByDomain\ArchIM\Product\ProductTrackingStrategy;
use ByDomain\ArchIM\Quantity\Unit;
use PHPUnit\Framework\TestCase;

class ConfigurableProductTypeFactoryTest extends TestCase
{
    public function test_product_type_will_be_crated_from_json_structure(): void
    {
        $config = Resource::jsonContent('product-types/example-product-type.json');

        $productType = new ConfigurableProductTypeFactory(
            new ApplicabilityConstraintFactory(),
            new FeatureValueConstraintFactory(),
        )
            ->create($config)
        ;

        self::assertEquals('example-product-type', $productType->id());
        self::assertEquals('example-product-type', $productType->name());
        self::assertEquals(Unit::pieces(), $productType->preferredUnit());
        self::assertEquals(ProductTrackingStrategy::INDIVIDUALLY_TRACKED, $productType->trackingStrategy());

        $features = $productType->featureTypes();
        self::assertEquals(5, $features->size());

        $featureWithAllowedValuesConstraint = $features->get('featureWithAllowedValuesConstraint');
        self::assertTrue($featureWithAllowedValuesConstraint->isMandatory());
        self::assertInstanceOf(AllowedValuesConstraint::class, $featureWithAllowedValuesConstraint->featureType()->constraint());

        $featureWithDateRangeConstraint = $features->get('featureWithDateRangeConstraint');
        self::assertTrue($featureWithDateRangeConstraint->isMandatory());
        self::assertInstanceOf(DateRangeConstraint::class, $featureWithDateRangeConstraint->featureType()->constraint());

        $featureWithNumericRangeConstraint = $features->get('featureWithNumericRangeConstraint');
        self::assertFalse($featureWithNumericRangeConstraint->isMandatory());
        self::assertInstanceOf(NumericRangeConstraint::class, $featureWithNumericRangeConstraint->featureType()->constraint());

        $featureWithRegexConstraint = $features->get('featureWithRegexConstraint');
        self::assertTrue($featureWithRegexConstraint->isMandatory());
        self::assertInstanceOf(RegexConstraint::class, $featureWithRegexConstraint->featureType()->constraint());
    }
}
