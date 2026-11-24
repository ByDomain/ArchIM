<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Package;

use ByDomain\ArchIM\Product\UuidProductIdentifier;
use PHPUnit\Framework\TestCase;

class SelectionRulesTest extends TestCase
{
    private UuidProductIdentifier $idA;
    private UuidProductIdentifier $idB;
    private SelectionRule $ruleA;
    private SelectionRule $ruleB;

    /** @var SelectedProduct[] */
    private array $bothSelected;

    /** @var SelectedProduct[] */
    private array $onlyA;

    /** @var SelectedProduct[] */
    private array $onlyB;

    /** @var SelectedProduct[] */
    private array $neither;

    protected function setUp(): void
    {
        $this->idA = UuidProductIdentifier::random();
        $this->idB = UuidProductIdentifier::random();

        $this->ruleA = SelectionRule::single(ProductSet::singleOf('A', $this->idA));
        $this->ruleB = SelectionRule::single(ProductSet::singleOf('B', $this->idB));

        $this->bothSelected = [new SelectedProduct($this->idA, 1), new SelectedProduct($this->idB, 1)];
        $this->onlyA = [new SelectedProduct($this->idA, 1)];
        $this->onlyB = [new SelectedProduct($this->idB, 1)];
        $this->neither = [];
    }

    public function test_and_should_be_satisfied_when_all_inner_rules_are_satisfied(): void
    {
        $rule = SelectionRule::and($this->ruleA, $this->ruleB);

        self::assertTrue($rule->isSatisfiedBy($this->bothSelected));
    }

    public function test_and_should_not_be_satisfied_when_any_inner_rule_is_not_satisfied(): void
    {
        $rule = SelectionRule::and($this->ruleA, $this->ruleB);

        self::assertFalse($rule->isSatisfiedBy($this->onlyA));
        self::assertFalse($rule->isSatisfiedBy($this->onlyB));
        self::assertFalse($rule->isSatisfiedBy($this->neither));
    }

    public function test_and_should_reject_construction_with_empty_rule_list(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Rules must not be empty');

        new AndRule([]);
    }

    public function test_or_should_be_satisfied_when_any_inner_rule_is_satisfied(): void
    {
        $rule = SelectionRule::or($this->ruleA, $this->ruleB);

        self::assertTrue($rule->isSatisfiedBy($this->bothSelected));
        self::assertTrue($rule->isSatisfiedBy($this->onlyA));
        self::assertTrue($rule->isSatisfiedBy($this->onlyB));
    }

    public function test_or_should_not_be_satisfied_when_no_inner_rule_is_satisfied(): void
    {
        $rule = SelectionRule::or($this->ruleA, $this->ruleB);

        self::assertFalse($rule->isSatisfiedBy($this->neither));
    }

    public function test_or_should_reject_construction_with_empty_rule_list(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Rules must not be empty');

        new OrRule([]);
    }

    public function test_not_should_invert_inner_rule_result(): void
    {
        $rule = SelectionRule::not($this->ruleA);

        self::assertFalse($rule->isSatisfiedBy($this->onlyA));
        self::assertTrue($rule->isSatisfiedBy($this->neither));
    }

    public function test_conditional_should_be_vacuously_satisfied_when_condition_is_not_met(): void
    {
        $rule = SelectionRule::ifThen($this->ruleA, $this->ruleB);

        self::assertTrue($rule->isSatisfiedBy($this->neither));
        self::assertTrue($rule->isSatisfiedBy($this->onlyB));
    }

    public function test_conditional_should_be_satisfied_when_condition_and_consequent_are_met(): void
    {
        $rule = SelectionRule::ifThen($this->ruleA, $this->ruleB);

        self::assertTrue($rule->isSatisfiedBy($this->bothSelected));
    }

    public function test_conditional_should_not_be_satisfied_when_condition_is_met_but_consequent_is_not(): void
    {
        $rule = SelectionRule::ifThen($this->ruleA, $this->ruleB);

        self::assertFalse($rule->isSatisfiedBy($this->onlyA));
    }

    public function test_conditional_should_reject_construction_with_empty_then_rules(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Then rules must not be empty');

        new ConditionalRule($this->ruleA, []);
    }
}
