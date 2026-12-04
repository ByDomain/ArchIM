<?php

declare(strict_types=1);

namespace ArchIM\Product;

use ArchIM\Product\Applicability\ApplicabilityConstraint;
use ArchIM\Product\Applicability\ApplicabilityContext;
use ArchIM\Quantity\Unit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ApplicabilityConstraintTest extends TestCase
{
    public function test_should_satisfy_equals_to_constraint(): void
    {
        $constraint = ApplicabilityConstraint::equalsTo('country', 'PL');
        $context = ApplicabilityContext::of(['country' => 'PL']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_equals_to_constraint_when_value_different(): void
    {
        $constraint = ApplicabilityConstraint::equalsTo('country', 'PL');
        $context = ApplicabilityContext::of(['country' => 'UK']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_equals_to_constraint_when_parameter_missing(): void
    {
        $constraint = ApplicabilityConstraint::equalsTo('country', 'PL');
        $context = ApplicabilityContext::empty();

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_in_constraint_when_value_in_set(): void
    {
        $constraint = ApplicabilityConstraint::in('channel', 'mobile', 'web', 'tablet');
        $context = ApplicabilityContext::of(['channel' => 'mobile']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_in_constraint_when_value_not_in_set(): void
    {
        $constraint = ApplicabilityConstraint::in('channel', 'mobile', 'web');
        $context = ApplicabilityContext::of(['channel' => 'desktop']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_greater_than_constraint(): void
    {
        $constraint = ApplicabilityConstraint::greaterThan('age', '18');
        $context = ApplicabilityContext::of(['age' => '25']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_greater_than_constraint_when_equal(): void
    {
        $constraint = ApplicabilityConstraint::greaterThan('age', '18');
        $context = ApplicabilityContext::of(['age' => '18']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_greater_than_constraint_when_less(): void
    {
        $constraint = ApplicabilityConstraint::greaterThan('age', '18');
        $context = ApplicabilityContext::of(['age' => '15']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_greater_than_constraint_when_not_numeric(): void
    {
        $constraint = ApplicabilityConstraint::greaterThan('age', '18');
        $context = ApplicabilityContext::of(['age' => 'adult']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_read_a_non_numeric_value_as_zero(): void
    {
        $context = ApplicabilityContext::of(['age' => 'unknown']);

        $this->assertFalse(ApplicabilityConstraint::greaterThan('age', '-1')->isSatisfiedBy($context));
        $this->assertFalse(ApplicabilityConstraint::lessThan('age', '1')->isSatisfiedBy($context));
        $this->assertFalse(ApplicabilityConstraint::between('age', '-1', '1')->isSatisfiedBy($context));
    }

    /** @return iterable<string, array{ApplicabilityConstraint, string, bool}> */
    public static function exact_comparison_provider(): iterable
    {
        yield 'a fraction above an integer threshold' => [ApplicabilityConstraint::greaterThan('weight', '5'), '5.5', true];
        yield 'the threshold written with more places' => [ApplicabilityConstraint::greaterThan('weight', '5'), '5.0000', false];
        yield 'a tenth of a millionth above' => [ApplicabilityConstraint::greaterThan('weight', '2.5'), '2.5000001', true];
        yield 'a fraction below a fractional threshold' => [ApplicabilityConstraint::lessThan('weight', '2.5'), '2.4999', true];
        yield 'a negative value below zero' => [ApplicabilityConstraint::lessThan('weight', '0'), '-0.1', true];
        yield 'beyond the range by a fraction' => [ApplicabilityConstraint::between('weight', '1.5', '2.5'), '2.51', false];
        yield 'at the fractional minimum' => [ApplicabilityConstraint::between('weight', '1.5', '2.5'), '1.50', true];
        yield 'a fraction beyond the precision of a float' => [ApplicabilityConstraint::greaterThan('weight', '123456789012'), '123456789012.0000001', true];
        yield 'a range of one value' => [ApplicabilityConstraint::between('weight', '2.5', '2.5'), '2.5', true];
        yield 'a number in exponent notation' => [ApplicabilityConstraint::greaterThan('weight', '5'), '1e3', false];
        yield 'a number with a trailing newline' => [ApplicabilityConstraint::greaterThan('weight', '5'), "6\n", false];
        yield 'a difference past the tenth decimal place' => [ApplicabilityConstraint::greaterThan('weight', '2.5'), '2.50000000001', true];
        yield 'equal with trailing zeros past the tenth place' => [ApplicabilityConstraint::lessThan('weight', '2.500000000000'), '2.5', false];
        yield 'a range whose minimum is above its maximum' => [ApplicabilityConstraint::between('weight', '2.5', '1.5'), '2', false];
        yield 'a number with spaces' => [ApplicabilityConstraint::greaterThan('weight', '5'), ' 6', false];
    }

    #[DataProvider('exact_comparison_provider')]
    public function test_should_compare_decimal_numbers_exactly(ApplicabilityConstraint $constraint, string $value, bool $satisfied): void
    {
        $this->assertSame($satisfied, $constraint->isSatisfiedBy(ApplicabilityContext::of(['weight' => $value])));
    }

    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function malformed_number_provider(): iterable
    {
        yield 'threshold of greaterThan' => [static fn() => ApplicabilityConstraint::greaterThan('weight', '5,5'), 'The threshold of greaterThan is a decimal number such as -12.5, got "5,5"'];
        yield 'threshold of lessThan' => [static fn() => ApplicabilityConstraint::lessThan('weight', ''), 'The threshold of lessThan is a decimal number such as -12.5, got ""'];
        yield 'minimum of between' => [static fn() => ApplicabilityConstraint::between('weight', '1e3', '2'), 'The minimum of between is a decimal number such as -12.5, got "1e3"'];
        yield 'maximum of between' => [static fn() => ApplicabilityConstraint::between('weight', '1', '.5'), 'The maximum of between is a decimal number such as -12.5, got ".5"'];
        yield 'threshold with a trailing newline' => [static fn() => ApplicabilityConstraint::greaterThan('weight', "6\n"), 'The threshold of greaterThan is a decimal number such as -12.5'];
    }

    /** @param \Closure(): mixed $make */
    #[DataProvider('malformed_number_provider')]
    public function test_should_refuse_a_constraint_on_a_malformed_number(\Closure $make, string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        $make();
    }

    public function test_should_satisfy_less_than_constraint(): void
    {
        $constraint = ApplicabilityConstraint::lessThan('age', '16');
        $context = ApplicabilityContext::of(['age' => '12']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_less_than_constraint_when_greater(): void
    {
        $constraint = ApplicabilityConstraint::lessThan('age', '16');
        $context = ApplicabilityContext::of(['age' => '20']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_between_constraint(): void
    {
        $constraint = ApplicabilityConstraint::between('age', '18', '65');
        $context = ApplicabilityContext::of(['age' => '30']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_between_constraint_at_min_boundary(): void
    {
        $constraint = ApplicabilityConstraint::between('age', '18', '65');
        $context = ApplicabilityContext::of(['age' => '18']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_between_constraint_at_max_boundary(): void
    {
        $constraint = ApplicabilityConstraint::between('age', '18', '65');
        $context = ApplicabilityContext::of(['age' => '65']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_between_constraint_when_outside_range(): void
    {
        $constraint = ApplicabilityConstraint::between('age', '18', '65');
        $context = ApplicabilityContext::of(['age' => '70']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_and_constraint_when_all_constraints_met(): void
    {
        $constraint = ApplicabilityConstraint::and(
            ApplicabilityConstraint::equalsTo('country', 'PL'),
            ApplicabilityConstraint::equalsTo('channel', 'mobile'),
        );
        $context = ApplicabilityContext::of(['country' => 'PL', 'channel' => 'mobile']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_and_constraint_when_one_constraint_not_met(): void
    {
        $constraint = ApplicabilityConstraint::and(
            ApplicabilityConstraint::equalsTo('country', 'PL'),
            ApplicabilityConstraint::equalsTo('channel', 'mobile'),
        );
        $context = ApplicabilityContext::of(['country' => 'PL', 'channel' => 'web']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_or_constraint_when_any_constraint_met(): void
    {
        $constraint = ApplicabilityConstraint::or(
            ApplicabilityConstraint::equalsTo('country', 'PL'),
            ApplicabilityConstraint::equalsTo('country', 'UK'),
        );
        $context = ApplicabilityContext::of(['country' => 'UK']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_or_constraint_when_no_constraint_met(): void
    {
        $constraint = ApplicabilityConstraint::or(
            ApplicabilityConstraint::equalsTo('country', 'PL'),
            ApplicabilityConstraint::equalsTo('country', 'UK'),
        );
        $context = ApplicabilityContext::of(['country' => 'DE']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_not_constraint(): void
    {
        $constraint = ApplicabilityConstraint::not(ApplicabilityConstraint::equalsTo('country', 'PL'));
        $context = ApplicabilityContext::of(['country' => 'UK']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_not_constraint(): void
    {
        $constraint = ApplicabilityConstraint::not(ApplicabilityConstraint::equalsTo('country', 'PL'));
        $context = ApplicabilityContext::of(['country' => 'PL']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_complex_nested_constraint(): void
    {
        // (country = PL OR country = UK) AND (channel = mobile OR channel = web) AND age < 16
        $constraint = ApplicabilityConstraint::and(
            ApplicabilityConstraint::or(
                ApplicabilityConstraint::equalsTo('country', 'PL'),
                ApplicabilityConstraint::equalsTo('country', 'UK'),
            ),
            ApplicabilityConstraint::or(
                ApplicabilityConstraint::equalsTo('channel', 'mobile'),
                ApplicabilityConstraint::equalsTo('channel', 'web'),
            ),
            ApplicabilityConstraint::lessThan('age', '16'),
        );

        $context = ApplicabilityContext::of(['country' => 'UK', 'channel' => 'mobile', 'age' => '12']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_complex_nested_constraint_when_one_part_fails(): void
    {
        $constraint = ApplicabilityConstraint::and(
            ApplicabilityConstraint::or(
                ApplicabilityConstraint::equalsTo('country', 'PL'),
                ApplicabilityConstraint::equalsTo('country', 'UK'),
            ),
            ApplicabilityConstraint::or(
                ApplicabilityConstraint::equalsTo('channel', 'mobile'),
                ApplicabilityConstraint::equalsTo('channel', 'web'),
            ),
            ApplicabilityConstraint::lessThan('age', '16'),
        );

        // Age is too high
        $context = ApplicabilityContext::of(['country' => 'UK', 'channel' => 'mobile', 'age' => '18']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_always_true_constraint(): void
    {
        $constraint = ApplicabilityConstraint::alwaysTrue();
        $context = ApplicabilityContext::empty();

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_always_true_constraint_with_any_context(): void
    {
        $constraint = ApplicabilityConstraint::alwaysTrue();
        $context = ApplicabilityContext::of(['country' => 'PL', 'channel' => 'mobile']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_use_applicability_constraint_in_product_type(): void
    {
        $mobileOnlyProduct = new ProductBuilder(
            UuidProductIdentifier::random(),
            ProductName::of('Mobile App Premium'),
            ProductDescription::of('Premium feature available only on mobile'),
        )
            ->asProductType(Unit::pieces(), ProductTrackingStrategy::IDENTICAL)
            ->withApplicabilityConstraint(ApplicabilityConstraint::equalsTo('channel', 'mobile'))
            ->build()
        ;

        $mobileContext = ApplicabilityContext::of(['channel' => 'mobile']);
        $webContext = ApplicabilityContext::of(['channel' => 'web']);

        $this->assertTrue($mobileOnlyProduct->isApplicableFor($mobileContext));
        $this->assertFalse($mobileOnlyProduct->isApplicableFor($webContext));
    }

    public function test_should_use_complex_applicability_constraint_in_product_type(): void
    {
        $pediatricProduct = new ProductBuilder(
            UuidProductIdentifier::random(),
            ProductName::of('Pediatric Service'),
            ProductDescription::of('Service for children'),
        )
            ->asProductType(Unit::pieces(), ProductTrackingStrategy::IDENTICAL)
            ->withApplicabilityConstraint(
                ApplicabilityConstraint::and(
                    ApplicabilityConstraint::or(
                        ApplicabilityConstraint::equalsTo('country', 'PL'),
                        ApplicabilityConstraint::equalsTo('country', 'UK'),
                    ),
                    ApplicabilityConstraint::or(
                        ApplicabilityConstraint::equalsTo('channel', 'mobile'),
                        ApplicabilityConstraint::equalsTo('channel', 'web'),
                    ),
                    ApplicabilityConstraint::lessThan('age', '16'),
                ),
            )
            ->build()
        ;

        $validContext = ApplicabilityContext::of(['country' => 'PL', 'channel' => 'mobile', 'age' => '10']);
        $invalidContextAge = ApplicabilityContext::of(['country' => 'PL', 'channel' => 'mobile', 'age' => '18']);
        $invalidContextCountry = ApplicabilityContext::of(['country' => 'DE', 'channel' => 'mobile', 'age' => '10']);

        $this->assertTrue($pediatricProduct->isApplicableFor($validContext));
        $this->assertFalse($pediatricProduct->isApplicableFor($invalidContextAge));
        $this->assertFalse($pediatricProduct->isApplicableFor($invalidContextCountry));
    }

    public function test_should_use_default_always_true_constraint_when_not_specified(): void
    {
        $product = ProductType::identical(
            UuidProductIdentifier::random(),
            ProductName::of('Universal Product'),
            ProductDescription::of('No restrictions'),
            Unit::pieces(),
        );

        $anyContext1 = ApplicabilityContext::empty();
        $anyContext2 = ApplicabilityContext::of(['country' => 'PL']);
        $anyContext3 = ApplicabilityContext::of(['channel' => 'mobile', 'age' => '99']);

        $this->assertTrue($product->isApplicableFor($anyContext1));
        $this->assertTrue($product->isApplicableFor($anyContext2));
        $this->assertTrue($product->isApplicableFor($anyContext3));
    }

    public function test_should_combine_constraints_with_in_operator(): void
    {
        $constraint = ApplicabilityConstraint::and(
            ApplicabilityConstraint::in('country', 'PL', 'UK', 'DE'),
            ApplicabilityConstraint::in('channel', 'mobile', 'web'),
        );

        $validContext = ApplicabilityContext::of(['country' => 'DE', 'channel' => 'web']);
        $invalidContext = ApplicabilityContext::of(['country' => 'FR', 'channel' => 'web']);

        $this->assertTrue($constraint->isSatisfiedBy($validContext));
        $this->assertFalse($constraint->isSatisfiedBy($invalidContext));
    }

    public function test_should_use_between_for_range_constraints(): void
    {
        $ageRestrictedProduct = new ProductBuilder(
            UuidProductIdentifier::random(),
            ProductName::of('Teen Product'),
            ProductDescription::of('For teenagers only'),
        )
            ->asProductType(Unit::pieces(), ProductTrackingStrategy::IDENTICAL)
            ->withApplicabilityConstraint(ApplicabilityConstraint::between('age', '13', '19'))
            ->build()
        ;

        $validContext = ApplicabilityContext::of(['age' => '15']);
        $tooYoung = ApplicabilityContext::of(['age' => '10']);
        $tooOld = ApplicabilityContext::of(['age' => '25']);

        $this->assertTrue($ageRestrictedProduct->isApplicableFor($validContext));
        $this->assertFalse($ageRestrictedProduct->isApplicableFor($tooYoung));
        $this->assertFalse($ageRestrictedProduct->isApplicableFor($tooOld));
    }
}
