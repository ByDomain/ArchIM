<?php

declare(strict_types=1);

namespace ArchIM\Product\Feature\Constraint;

use ArchIM\Product\Feature\FeatureValueType;
use ArchIM\Product\Feature\ProductFeatureType;
use ArchIM\Product\ProductName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FeatureValueConstraintsTest extends TestCase
{
    #[Test]
    public function a_range_includes_its_edges(): void
    {
        $integers = NumericRangeConstraint::between(1, 10);
        $dates = DateRangeConstraint::between('2026-01-01', '2026-12-31');

        self::assertSame([false, true, true, false], array_map($integers->isValid(...), [0, 1, 10, 11]));
        self::assertFalse($integers->isValid('5'));
        self::assertSame(
            [false, true, true, false],
            array_map(static fn(string $date): bool => $dates->isValid(new \DateTimeImmutable($date)), ['2025-12-31', '2026-01-01', '2026-12-31', '2027-01-01']),
        );
    }

    #[Test]
    public function a_decimal_range_takes_numeric_strings_between_its_edges(): void
    {
        $weights = DecimalRangeConstraint::of('1.5', '2.5');

        self::assertSame(
            [false, true, true, true, false, false, false],
            array_map($weights->isValid(...), ['1.4999', '1.5', '2.0', '2.5', '2.5001', 'heavy', 2.0]),
        );
    }

    #[Test]
    public function a_range_may_hold_one_value(): void
    {
        self::assertTrue(DecimalRangeConstraint::of('1.5', '1.5')->isValid('1.5'));
        self::assertTrue(NumericRangeConstraint::between(3, 3)->isValid(3));
    }

    #[Test]
    public function allowed_values_are_distinct(): void
    {
        $colours = new AllowedValuesConstraint(['red', 'blue', 'red']);

        self::assertSame(['red', 'blue'], $colours->allowedValues());
        self::assertSame('one of: {red, blue}', $colours->desc());
    }

    #[Test]
    public function a_pattern_may_hold_a_slash(): void
    {
        $fraction = RegexConstraint::of('^\d+/\d+$');

        self::assertTrue($fraction->isValid('1/2'));
        self::assertFalse($fraction->isValid('1-2'));
        self::assertSame('text matching pattern: ^\d+/\d+$', $fraction->desc());
    }

    #[Test]
    public function an_unconstrained_value_is_described_by_its_type(): void
    {
        self::assertSame('any decimal', new Unconstrained(FeatureValueType::DECIMAL)->desc());
    }

    /** @return iterable<string, array{string}> */
    public static function name_provider(): iterable
    {
        yield 'zero' => ['0'];
        yield 'spaces only' => ['   '];
        yield 'one character' => ['A'];
    }

    #[Test]
    #[DataProvider('name_provider')]
    public function a_product_and_a_feature_type_may_be_named_with_any_characters(string $name): void
    {
        self::assertSame($name, ProductName::of($name)->value);
        self::assertSame($name, ProductFeatureType::unconstrained($name, FeatureValueType::TEXT)->name());
    }

    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function malformed_provider(): iterable
    {
        yield 'integer range ending before it starts' => [static fn() => NumericRangeConstraint::between(2, 1), 'min must be less than or equal to max'];
        yield 'decimal range ending before it starts' => [static fn() => DecimalRangeConstraint::of('2', '1.5'), 'min must be less than or equal to max'];
        yield 'decimal range from an exponent' => [static fn() => DecimalRangeConstraint::of('1e3', '2000'), 'The minimum of a decimal range is a decimal number such as -12.5, got "1e3"'];
        yield 'decimal range to no whole part' => [static fn() => DecimalRangeConstraint::of('0', '.5'), 'The maximum of a decimal range is a decimal number such as -12.5, got ".5"'];
        yield 'date range ending before it starts' => [static fn() => DateRangeConstraint::between('2026-02-01', '2026-01-01'), 'from must be before or equal to to'];
        yield 'no allowed values' => [static fn() => new AllowedValuesConstraint([]), 'Allowed values cannot be empty'];
        yield 'an allowed value not a string' => [static fn() => new AllowedValuesConstraint(['red', 1]), 'Allowed values must be strings only'];
        yield 'empty pattern' => [static fn() => RegexConstraint::of(''), 'Pattern cannot be empty'];
        yield 'product without a name' => [static fn() => ProductName::of(''), 'ProductName cannot be empty'];
        yield 'feature type without a name' => [static fn() => ProductFeatureType::unconstrained('', FeatureValueType::TEXT), 'Feature type name cannot be empty'];
    }

    /** @param \Closure(): mixed $make */
    #[Test]
    #[DataProvider('malformed_provider')]
    public function a_malformed_constraint_or_name_is_refused(\Closure $make, string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        $make();
    }
}
