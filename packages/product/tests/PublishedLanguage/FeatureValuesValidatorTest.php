<?php

declare(strict_types=1);

namespace ArchIM\Product\PublishedLanguage;

use ArchIM\Product\Feature\FeatureValueType;
use ArchIM\Product\Feature\ProductFeatureType;
use ArchIM\Product\Feature\ProductFeatureTypeDefinition;
use ArchIM\Product\Feature\ProductFeatureTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FeatureValuesValidatorTest extends TestCase
{
    #[Test]
    #[DataProvider('validValues')]
    public function accepts_valid_values(array $values): void
    {
        $result = new FeatureValuesValidator()->validate(self::penFeatures(), $values);

        self::assertFalse($result->hasIssues());
    }

    public static function validValues(): \Generator
    {
        yield 'allowed colour' => [['colour' => 'blue']];
        yield 'several allowed colours' => [['colour' => ['blue', 'black']]];
        yield 'pieces within range' => [['piecesPerPack' => 10]];
        yield 'batch code matching the pattern' => [['batchCode' => 'PL-123']];
        yield 'production date within range' => [['producedOn' => '2026-05-01']];
        yield 'boolean flag' => [['refillable' => true]];
        yield 'empty values are skipped' => [['colour' => '', 'batchCode' => null, 'piecesPerPack' => []]];
    }

    #[Test]
    #[DataProvider('invalidValues')]
    public function rejects_invalid_values(array $values, string $field, string $invalidValue): void
    {
        $issues = new FeatureValuesValidator()->validate(self::penFeatures(), $values)->issues;

        self::assertCount(1, $issues);
        self::assertSame($field, $issues[0]->field);
        self::assertSame($invalidValue, $issues[0]->invalidValue);
    }

    public static function invalidValues(): \Generator
    {
        yield 'colour not allowed' => [['colour' => 'green'], 'colour', 'green'];
        yield 'pieces out of range' => [['piecesPerPack' => 500], 'piecesPerPack', '500'];
        yield 'pieces not an integer' => [['piecesPerPack' => 'many'], 'piecesPerPack', 'many'];
        yield 'batch code not matching the pattern' => [['batchCode' => 'abc'], 'batchCode', 'abc'];
        yield 'production date in wrong format' => [['producedOn' => 'not-a-date'], 'producedOn', 'not-a-date'];
        yield 'production date out of range' => [['producedOn' => '2030-01-01'], 'producedOn', '2030-01-01'];
        yield 'boolean expected, string given' => [['refillable' => 'yes'], 'refillable', 'yes'];
    }

    #[Test]
    public function ignores_unknown_fields(): void
    {
        $result = new FeatureValuesValidator()->validate(self::penFeatures(), ['inkViscosity' => 'high']);

        self::assertFalse($result->hasIssues());
        self::assertSame([], $result->attributes);
    }

    #[Test]
    public function validates_each_array_element_individually(): void
    {
        $issues = new FeatureValuesValidator()->validate(self::penFeatures(), ['colour' => ['blue', 'green', 'pink']])->issues;

        self::assertSame(['green', 'pink'], array_map(static fn(FeatureValueIssue $issue): string => $issue->invalidValue, $issues));
    }

    #[Test]
    public function emits_one_issue_per_invalid_field(): void
    {
        $issues = new FeatureValuesValidator()->validate(self::penFeatures(), [
            'colour' => 'green',
            'batchCode' => 'abc',
            'piecesPerPack' => 10,
        ])->issues;

        self::assertSame(['colour', 'batchCode'], array_map(static fn(FeatureValueIssue $issue): string => $issue->field, $issues));
    }

    #[Test]
    public function exposes_canonical_attributes(): void
    {
        $attributes = new FeatureValuesValidator()->validate(self::penFeatures(), [
            'piecesPerPack' => 10,
            'refillable' => true,
            'producedOn' => '2026-05-01T10:00:00+02:00',
            'colour' => ['blue', 'black'],
        ])->attributes;

        self::assertSame([
            'piecesPerPack' => '10',
            'refillable' => 'true',
            'producedOn' => '2026-05-01',
            'colour' => '["blue","black"]',
        ], $attributes);
    }

    #[Test]
    public function goes_on_past_empty_and_unknown_fields(): void
    {
        $attributes = new FeatureValuesValidator()->validate(self::penFeatures(), [
            'batchCode' => '',
            'inkViscosity' => 'high',
            'colour' => 'blue',
        ])->attributes;

        self::assertSame(['colour' => 'blue'], $attributes);
    }

    #[Test]
    public function does_not_expose_attribute_for_invalid_field(): void
    {
        $result = new FeatureValuesValidator()->validate(self::penFeatures(), ['colour' => ['blue', 'green']]);

        self::assertArrayNotHasKey('colour', $result->attributes);
    }

    private static function penFeatures(): ProductFeatureTypes
    {
        return ProductFeatureTypes::of(
            ProductFeatureTypeDefinition::mandatory(ProductFeatureType::withAllowedValues('colour', 'blue', 'black', 'red')),
            ProductFeatureTypeDefinition::optional(ProductFeatureType::withNumericRange('piecesPerPack', 1, 100)),
            ProductFeatureTypeDefinition::optional(ProductFeatureType::withRegex('batchCode', '^[A-Z]{2}-[0-9]{3}$')),
            ProductFeatureTypeDefinition::optional(ProductFeatureType::withDateRange('producedOn', '2026-01-01', '2026-12-31')),
            ProductFeatureTypeDefinition::optional(ProductFeatureType::unconstrained('refillable', FeatureValueType::BOOLEAN)),
        );
    }
}
