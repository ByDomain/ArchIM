<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ProductTypeFactory;

use ByDomain\ArchIM\Product\Feature\Constraint\AllowedValuesConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\DateRangeConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\DecimalRangeConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\NumericRangeConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\RegexConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\Unconstrained;
use ByDomain\ArchIM\Product\Feature\FeatureValueType;
use PHPUnit\Framework\TestCase;

class FeatureValueConstraintFactoryTest extends TestCase
{
    private FeatureValueConstraintFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new FeatureValueConstraintFactory();
    }

    public function test_creates_unconstrained_constraint(): void
    {
        $constraint = $this->factory->create([
            'type' => 'UNCONSTRAINED',
            'valueType' => 'DATE',
        ]);

        self::assertInstanceOf(Unconstrained::class, $constraint);
        self::assertSame(FeatureValueType::DATE, $constraint->valueType());
    }

    public function test_creates_allowed_values_constraint(): void
    {
        $constraint = $this->factory->create([
            'type' => 'ALLOWED_VALUES',
            'allowedValues' => ['foo', 'bar', 'baz'],
        ]);

        self::assertInstanceOf(AllowedValuesConstraint::class, $constraint);
        self::assertSame(['foo', 'bar', 'baz'], $constraint->allowedValues());
    }

    public function test_creates_date_range_constraint(): void
    {
        $constraint = $this->factory->create([
            'type' => 'DATE_RANGE',
            'min' => '2022-01-01',
            'max' => '2022-12-31',
        ]);

        self::assertInstanceOf(DateRangeConstraint::class, $constraint);
        self::assertSame('2022-01-01', $constraint->from()->format('Y-m-d'));
        self::assertSame('2022-12-31', $constraint->to()->format('Y-m-d'));
    }

    public function test_creates_decimal_range_constraint(): void
    {
        $constraint = $this->factory->create([
            'type' => 'DECIMAL_RANGE',
            'min' => '13.2345',
            'max' => '99.9999',
        ]);

        self::assertInstanceOf(DecimalRangeConstraint::class, $constraint);
        self::assertSame('13.2345', $constraint->min());
        self::assertSame('99.9999', $constraint->max());
    }

    public function test_creates_numeric_range_constraint(): void
    {
        $constraint = $this->factory->create([
            'type' => 'NUMERIC_RANGE',
            'min' => '1',
            'max' => '100',
        ]);

        self::assertInstanceOf(NumericRangeConstraint::class, $constraint);
        self::assertSame(1, $constraint->min());
        self::assertSame(100, $constraint->max());
    }

    public function test_creates_regex_constraint(): void
    {
        $pattern = '^[0-9a-fA-F]{8}$';
        $constraint = $this->factory->create([
            'type' => 'REGEX',
            'pattern' => $pattern,
        ]);

        self::assertInstanceOf(RegexConstraint::class, $constraint);
        self::assertSame($pattern, $constraint->pattern());
    }

    public function test_throws_on_unknown_constraint_type(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->factory->create(['type' => 'UNKNOWN_TYPE']);
    }
}
