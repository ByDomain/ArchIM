<?php

declare(strict_types=1);

namespace ArchIM\Product\ProductTypeFactory;

use ArchIM\Product\Applicability\ApplicabilityConstraint;
use ArchIM\Product\Applicability\ApplicabilityContext;
use PHPUnit\Framework\TestCase;

final class ApplicabilityConstraintFactoryTest extends TestCase
{
    private ApplicabilityConstraintFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new ApplicabilityConstraintFactory();
    }

    public function test_always_true(): void
    {
        $constraint = $this->factory->create(['type' => 'alwaysTrue']);

        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::empty()));
    }

    public function test_equals(): void
    {
        $constraint = $this->factory->create(['type' => 'equals', 'parameter' => 'market', 'value' => 'PL']);

        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::of(['market' => 'PL'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::of(['market' => 'DE'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::empty()));
    }

    public function test_in(): void
    {
        $constraint = $this->factory->create(['type' => 'in', 'parameter' => 'scope', 'values' => ['retail', 'wholesale']]);

        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::of(['scope' => 'retail'])));
        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::of(['scope' => 'wholesale'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::of(['scope' => 'other'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::empty()));
    }

    public function test_greater_than(): void
    {
        $constraint = $this->factory->create(['type' => 'greaterThan', 'parameter' => 'count', 'threshold' => '5']);

        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::of(['count' => '6'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::of(['count' => '5'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::of(['count' => '4'])));
    }

    public function test_less_than(): void
    {
        $constraint = $this->factory->create(['type' => 'lessThan', 'parameter' => 'count', 'threshold' => '5']);

        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::of(['count' => '4'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::of(['count' => '5'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::of(['count' => '6'])));
    }

    public function test_between(): void
    {
        $constraint = $this->factory->create(['type' => 'between', 'parameter' => 'year', 'min' => '2020', 'max' => '2030']);

        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::of(['year' => '2025'])));
        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::of(['year' => '2020'])));
        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::of(['year' => '2030'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::of(['year' => '2019'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::of(['year' => '2031'])));
    }

    public function test_whole_numbers_are_read_as_decimal_numbers(): void
    {
        self::assertEquals(ApplicabilityConstraint::greaterThan('count', '5'), $this->factory->create(['type' => 'greaterThan', 'parameter' => 'count', 'threshold' => 5]));
        self::assertEquals(ApplicabilityConstraint::lessThan('count', '-5'), $this->factory->create(['type' => 'lessThan', 'parameter' => 'count', 'threshold' => -5]));
        self::assertEquals(ApplicabilityConstraint::between('year', '2020', '2030'), $this->factory->create(['type' => 'between', 'parameter' => 'year', 'min' => 2020, 'max' => 2030]));
    }

    public function test_fractions_are_read_exactly(): void
    {
        $constraint = $this->factory->create(['type' => 'between', 'parameter' => 'weight', 'min' => '1.5', 'max' => '2.5']);

        self::assertSame(['type' => 'between', 'parameter' => 'weight', 'min' => '1.5', 'max' => '2.5'], $constraint->toConfig());
    }

    public function test_not(): void
    {
        $constraint = $this->factory->create([
            'type' => 'not',
            'constraint' => ['type' => 'equals', 'parameter' => 'region', 'value' => 'excluded'],
        ]);

        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::of(['region' => 'included'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::of(['region' => 'excluded'])));
    }

    public function test_and(): void
    {
        $constraint = $this->factory->create([
            'type' => 'and',
            'constraints' => [
                ['type' => 'equals', 'parameter' => 'market', 'value' => 'PL'],
                ['type' => 'equals', 'parameter' => 'scope', 'value' => 'retail'],
            ],
        ]);

        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::of(['market' => 'PL', 'scope' => 'retail'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::of(['market' => 'PL', 'scope' => 'wholesale'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::of(['market' => 'DE', 'scope' => 'retail'])));
    }

    public function test_or(): void
    {
        $constraint = $this->factory->create([
            'type' => 'or',
            'constraints' => [
                ['type' => 'equals', 'parameter' => 'scope', 'value' => 'retail'],
                ['type' => 'equals', 'parameter' => 'scope', 'value' => 'wholesale'],
            ],
        ]);

        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::of(['scope' => 'retail'])));
        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::of(['scope' => 'wholesale'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::of(['scope' => 'other'])));
    }

    public function test_nested_composite(): void
    {
        $constraint = $this->factory->create([
            'type' => 'and',
            'constraints' => [
                ['type' => 'equals', 'parameter' => 'market', 'value' => 'PL'],
                [
                    'type' => 'or',
                    'constraints' => [
                        ['type' => 'in', 'parameter' => 'scope', 'values' => ['retail', 'wholesale']],
                        ['type' => 'not', 'constraint' => ['type' => 'equals', 'parameter' => 'region', 'value' => 'excluded']],
                    ],
                ],
            ],
        ]);

        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::of(['market' => 'PL', 'scope' => 'retail'])));
        self::assertTrue($constraint->isSatisfiedBy(ApplicabilityContext::of(['market' => 'PL', 'region' => 'allowed'])));
        self::assertFalse($constraint->isSatisfiedBy(ApplicabilityContext::of(['market' => 'DE', 'scope' => 'retail'])));
    }

    public function test_unknown_type_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Unknown applicability constraint type 'unknown'");

        $this->factory->create(['type' => 'unknown']);
    }
}
