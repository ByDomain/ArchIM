<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ProductFeatureInstanceTest extends TestCase
{
    public function test_of_creates_instance_with_feature_type_and_value(): void
    {
        $type = ProductFeatureType::unconstrained('color', FeatureValueType::TEXT);

        $instance = ProductFeatureInstance::of($type, 'blue');

        self::assertSame($type, $instance->featureType());
        self::assertSame('blue', $instance->value());
    }

    public function test_constructor_rejects_null_value(): void
    {
        $type = ProductFeatureType::unconstrained('color', FeatureValueType::TEXT);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Feature value must be defined');

        ProductFeatureInstance::of($type, null);
    }

    public function test_constructor_rejects_value_of_wrong_type(): void
    {
        $type = ProductFeatureType::unconstrained('size', FeatureValueType::INTEGER);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('expects type integer but got string');

        ProductFeatureInstance::of($type, 'forty');
    }

    public function test_constructor_rejects_value_violating_constraint(): void
    {
        $type = ProductFeatureType::withAllowedValues('locale', 'en', 'de');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid value 'fr' for feature 'locale'");

        ProductFeatureInstance::of($type, 'fr');
    }

    public function test_from_string_parses_value_via_constraint(): void
    {
        $type = ProductFeatureType::unconstrained('count', FeatureValueType::INTEGER);

        $instance = ProductFeatureInstance::fromString($type, '42');

        self::assertSame(42, $instance->value());
    }

    public function test_is_of_type_compares_feature_types_by_name(): void
    {
        $colorA = ProductFeatureType::unconstrained('color', FeatureValueType::TEXT);
        $colorB = ProductFeatureType::unconstrained('color', FeatureValueType::TEXT);
        $size = ProductFeatureType::unconstrained('size', FeatureValueType::INTEGER);

        $instance = ProductFeatureInstance::of($colorA, 'blue');

        self::assertTrue($instance->isOfType($colorB));
        self::assertFalse($instance->isOfType($size));
    }

    public function test_equals_when_feature_type_and_value_match(): void
    {
        $type = ProductFeatureType::unconstrained('color', FeatureValueType::TEXT);
        $left = ProductFeatureInstance::of($type, 'blue');
        $right = ProductFeatureInstance::of($type, 'blue');

        self::assertTrue($left->equals($right));
    }

    public function test_not_equal_when_values_differ(): void
    {
        $type = ProductFeatureType::unconstrained('color', FeatureValueType::TEXT);
        $left = ProductFeatureInstance::of($type, 'blue');
        $right = ProductFeatureInstance::of($type, 'red');

        self::assertFalse($left->equals($right));
    }

    public function test_not_equal_when_feature_types_differ(): void
    {
        $color = ProductFeatureType::unconstrained('color', FeatureValueType::TEXT);
        $shade = ProductFeatureType::unconstrained('shade', FeatureValueType::TEXT);

        self::assertFalse(
            ProductFeatureInstance::of($color, 'blue')
                ->equals(ProductFeatureInstance::of($shade, 'blue')),
        );
    }

    public function test_as_string_returns_value_when_text_typed(): void
    {
        $instance = ProductFeatureInstance::of(
            ProductFeatureType::unconstrained('color', FeatureValueType::TEXT),
            'blue',
        );

        self::assertSame('blue', $instance->asString());
    }

    public function test_as_int_returns_value_when_integer_typed(): void
    {
        $instance = ProductFeatureInstance::of(
            ProductFeatureType::unconstrained('count', FeatureValueType::INTEGER),
            42,
        );

        self::assertSame(42, $instance->asInt());
    }

    public function test_as_boolean_returns_value_when_boolean_typed(): void
    {
        $instance = ProductFeatureInstance::of(
            ProductFeatureType::unconstrained('enabled', FeatureValueType::BOOLEAN),
            true,
        );

        self::assertTrue($instance->asBoolean());
    }

    #[DataProvider('typedAccessorsWithMismatchedValues')]
    public function test_typed_accessor_throws_when_value_is_not_expected_type(
        FeatureValueType $valueType,
        mixed $value,
        string $accessor,
        string $expectedTypeWord,
    ): void {
        $instance = ProductFeatureInstance::of(
            ProductFeatureType::unconstrained('feat', $valueType),
            $value,
        );

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage("Feature 'feat' value is not {$expectedTypeWord}");

        $instance->{$accessor}();
    }

    public static function typedAccessorsWithMismatchedValues(): \Generator
    {
        yield 'asString on integer value' => [FeatureValueType::INTEGER, 42, 'asString', 'a string'];

        yield 'asInt on text value' => [FeatureValueType::TEXT, 'blue', 'asInt', 'an integer'];

        yield 'asDate on text value' => [FeatureValueType::TEXT, 'blue', 'asDate', 'a date'];

        yield 'asBoolean on text value' => [FeatureValueType::TEXT, 'blue', 'asBoolean', 'a boolean'];
    }
}
