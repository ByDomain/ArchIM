<?php

declare(strict_types=1);

namespace ArchIM\Product\ProductTypeFactory;

use ArchIM\Product\Feature\Constraint\AllowedValuesConstraint;
use ArchIM\Product\Feature\Constraint\DateRangeConstraint;
use ArchIM\Product\Feature\Constraint\NumericRangeConstraint;
use ArchIM\Product\Feature\Constraint\RegexConstraint;
use ArchIM\Product\Feature\Constraint\Unconstrained;
use ArchIM\Product\Feature\FeatureValueType;
use ArchIM\Product\Fixtures\Resource;
use ArchIM\Product\ProductTrackingStrategy;
use ArchIM\Quantity\Unit;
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

    public function test_a_feature_is_optional_text_unless_configured_and_metadata_is_kept(): void
    {
        $factory = new ConfigurableProductTypeFactory(new ApplicabilityConstraintFactory(), new FeatureValueConstraintFactory());

        $productType = $factory->create(['id' => 'note', 'features' => [['name' => 'remark']], 'metadata' => ['category' => 'paper']]);
        $remark = $productType->featureTypes()->get('remark');
        self::assertFalse($remark->isMandatory());
        self::assertEquals(new Unconstrained(FeatureValueType::TEXT), $remark->featureType()->constraint());
        self::assertSame(['category' => 'paper'], $productType->metadata()->toArray());

        self::assertSame([], $factory->create(['id' => 'note', 'features' => []])->metadata()->toArray());

        $pages = $factory->create(['id' => 'note', 'features' => [['name' => 'pages', 'type' => 'INTEGER']]])->featureTypes()->get('pages');
        self::assertEquals(new Unconstrained(FeatureValueType::INTEGER), $pages->featureType()->constraint());
    }
}
