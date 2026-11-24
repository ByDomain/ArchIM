<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature;

use PHPUnit\Framework\TestCase;

class ProductFeatureInstancesTest extends TestCase
{
    private ProductFeatureType $color;
    private ProductFeatureType $size;
    private ProductFeatureInstance $blueColor;
    private ProductFeatureInstance $largeSize;

    protected function setUp(): void
    {
        $this->color = ProductFeatureType::unconstrained('color', FeatureValueType::TEXT);
        $this->size = ProductFeatureType::unconstrained('size', FeatureValueType::INTEGER);
        $this->blueColor = ProductFeatureInstance::of($this->color, 'blue');
        $this->largeSize = ProductFeatureInstance::of($this->size, 42);
    }

    public function test_empty_factory_creates_collection_with_no_instances(): void
    {
        $instances = ProductFeatureInstances::empty();

        self::assertTrue($instances->isEmpty());
        self::assertSame(0, $instances->size());
        self::assertSame([], $instances->all());
    }

    public function test_of_factory_creates_collection_from_instances(): void
    {
        $instances = ProductFeatureInstances::of($this->blueColor, $this->largeSize);

        self::assertFalse($instances->isEmpty());
        self::assertSame(2, $instances->size());
        self::assertSame([$this->blueColor, $this->largeSize], $instances->all());
    }

    public function test_last_instance_wins_when_constructor_receives_duplicates_of_same_feature_name(): void
    {
        $blue = ProductFeatureInstance::of($this->color, 'blue');
        $red = ProductFeatureInstance::of($this->color, 'red');

        $instances = ProductFeatureInstances::of($blue, $red);

        self::assertSame(1, $instances->size());
        self::assertSame('red', $instances->get('color')->value());
    }

    public function test_get_returns_instance_by_feature_name(): void
    {
        $instances = ProductFeatureInstances::of($this->blueColor, $this->largeSize);

        self::assertSame($this->blueColor, $instances->get('color'));
        self::assertSame($this->largeSize, $instances->get('size'));
    }

    public function test_get_returns_null_when_feature_name_is_absent(): void
    {
        $instances = ProductFeatureInstances::of($this->blueColor);

        self::assertNull($instances->get('size'));
    }

    public function test_get_resolves_by_product_feature_type(): void
    {
        $instances = ProductFeatureInstances::of($this->blueColor);

        self::assertSame($this->blueColor, $instances->get($this->color));
        self::assertNull($instances->get($this->size));
    }

    public function test_has_checks_feature_presence_by_name_and_type(): void
    {
        $instances = ProductFeatureInstances::of($this->blueColor);

        self::assertTrue($instances->has('color'));
        self::assertTrue($instances->has($this->color));
        self::assertFalse($instances->has('size'));
        self::assertFalse($instances->has($this->size));
    }

    public function test_validate_against_passes_when_mandatory_features_are_present_and_known(): void
    {
        $featureTypes = ProductFeatureTypes::of(
            new ProductFeatureTypeDefinition($this->color, true),
            new ProductFeatureTypeDefinition($this->size, false),
        );
        $instances = ProductFeatureInstances::of($this->blueColor);

        $instances->validateAgainst($featureTypes);

        $this->expectNotToPerformAssertions();
    }

    public function test_validate_against_rejects_missing_mandatory_feature(): void
    {
        $featureTypes = ProductFeatureTypes::of(
            new ProductFeatureTypeDefinition($this->color, true),
        );
        $instances = ProductFeatureInstances::empty();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Mandatory feature 'color' is missing");

        $instances->validateAgainst($featureTypes);
    }

    public function test_validate_against_rejects_unknown_feature(): void
    {
        $featureTypes = ProductFeatureTypes::of(
            new ProductFeatureTypeDefinition($this->color, true),
        );
        $instances = ProductFeatureInstances::of($this->blueColor, $this->largeSize);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Feature 'size' is not defined in ProductType");

        $instances->validateAgainst($featureTypes);
    }
}
