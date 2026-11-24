<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Product\Applicability\ApplicabilityConstraint;
use ByDomain\ArchIM\Product\Applicability\ApplicabilityContext;
use ByDomain\ArchIM\Quantity\Unit;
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
        $constraint = ApplicabilityConstraint::greaterThan('age', 18);
        $context = ApplicabilityContext::of(['age' => '25']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_greater_than_constraint_when_equal(): void
    {
        $constraint = ApplicabilityConstraint::greaterThan('age', 18);
        $context = ApplicabilityContext::of(['age' => '18']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_greater_than_constraint_when_less(): void
    {
        $constraint = ApplicabilityConstraint::greaterThan('age', 18);
        $context = ApplicabilityContext::of(['age' => '15']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_greater_than_constraint_when_not_numeric(): void
    {
        $constraint = ApplicabilityConstraint::greaterThan('age', 18);
        $context = ApplicabilityContext::of(['age' => 'adult']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_less_than_constraint(): void
    {
        $constraint = ApplicabilityConstraint::lessThan('age', 16);
        $context = ApplicabilityContext::of(['age' => '12']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_less_than_constraint_when_greater(): void
    {
        $constraint = ApplicabilityConstraint::lessThan('age', 16);
        $context = ApplicabilityContext::of(['age' => '20']);

        $this->assertFalse($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_between_constraint(): void
    {
        $constraint = ApplicabilityConstraint::between('age', 18, 65);
        $context = ApplicabilityContext::of(['age' => '30']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_between_constraint_at_min_boundary(): void
    {
        $constraint = ApplicabilityConstraint::between('age', 18, 65);
        $context = ApplicabilityContext::of(['age' => '18']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_satisfy_between_constraint_at_max_boundary(): void
    {
        $constraint = ApplicabilityConstraint::between('age', 18, 65);
        $context = ApplicabilityContext::of(['age' => '65']);

        $this->assertTrue($constraint->isSatisfiedBy($context));
    }

    public function test_should_not_satisfy_between_constraint_when_outside_range(): void
    {
        $constraint = ApplicabilityConstraint::between('age', 18, 65);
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
            ApplicabilityConstraint::lessThan('age', 16),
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
            ApplicabilityConstraint::lessThan('age', 16),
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
                    ApplicabilityConstraint::lessThan('age', 16),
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
            ->withApplicabilityConstraint(ApplicabilityConstraint::between('age', 13, 19))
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
