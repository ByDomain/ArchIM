<?php

declare(strict_types=1);

namespace ArchIM\Quantity\Money;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    #[Test]
    public function of_uppercases_currency_code(): void
    {
        $money = Money::of(100, 'eur');

        self::assertSame('EUR', $money->currency());
    }

    #[Test]
    public function of_accepts_numeric_and_string_amounts(): void
    {
        $fromInt = Money::of(100, 'EUR');
        $fromFloat = Money::of(100.0, 'EUR');
        $fromString = Money::of('100', 'EUR');

        self::assertTrue($fromInt->equals($fromFloat));
        self::assertTrue($fromInt->equals($fromString));
    }

    #[Test]
    public function zero_builds_a_zero_amount(): void
    {
        $zero = Money::zero('EUR');

        self::assertTrue($zero->isZero());
        self::assertSame('0', $zero->value());
        self::assertSame('EUR', $zero->currency());
    }

    #[Test]
    public function value_strips_trailing_zeros_and_dot(): void
    {
        $money = Money::of('100.5000', 'EUR');

        self::assertSame('100.5', $money->value());
    }

    #[Test]
    public function value_returns_zero_for_zero_amount(): void
    {
        $money = Money::of(0, 'EUR');

        self::assertSame('0', $money->value());
    }

    #[Test]
    public function to_string_combines_currency_and_value(): void
    {
        $money = Money::of('42.5', 'EUR');

        self::assertSame('EUR 42.5', (string) $money);
    }

    #[Test]
    public function add_sums_same_currency_amounts(): void
    {
        $first = Money::of(100, 'EUR');
        $second = Money::of('25.5', 'EUR');

        $sum = $first->add($second);

        self::assertTrue($sum->equals(Money::of('125.5', 'EUR')));
    }

    #[Test]
    public function add_rejects_currency_mismatch(): void
    {
        $eur = Money::of(100, 'EUR');
        $usd = Money::of(100, 'USD');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Currency mismatch: EUR vs USD');

        $eur->add($usd);
    }

    #[Test]
    public function subtract_subtracts_same_currency_amounts(): void
    {
        $first = Money::of(100, 'EUR');
        $second = Money::of('30', 'EUR');

        $difference = $first->subtract($second);

        self::assertTrue($difference->equals(Money::of(70, 'EUR')));
    }

    #[Test]
    public function subtract_can_produce_negative_result(): void
    {
        $first = Money::of(10, 'EUR');
        $second = Money::of(25, 'EUR');

        $difference = $first->subtract($second);

        self::assertTrue($difference->isNegative());
        self::assertTrue($difference->equals(Money::of(-15, 'EUR')));
    }

    #[Test]
    public function subtract_rejects_currency_mismatch(): void
    {
        $eur = Money::of(100, 'EUR');
        $usd = Money::of(50, 'USD');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Currency mismatch: EUR vs USD');

        $eur->subtract($usd);
    }

    #[Test]
    public function negate_flips_sign_of_positive(): void
    {
        $money = Money::of(100, 'EUR');

        $negated = $money->negate();

        self::assertTrue($negated->equals(Money::of(-100, 'EUR')));
        self::assertTrue($negated->isNegative());
    }

    #[Test]
    public function negate_flips_sign_of_negative(): void
    {
        $money = Money::of(-50, 'EUR');

        $negated = $money->negate();

        self::assertTrue($negated->equals(Money::of(50, 'EUR')));
        self::assertFalse($negated->isNegative());
    }

    #[Test]
    public function abs_returns_itself_for_non_negative(): void
    {
        $money = Money::of(100, 'EUR');

        self::assertTrue($money->abs()->equals($money));
    }

    #[Test]
    public function abs_flips_sign_for_negative(): void
    {
        $money = Money::of(-100, 'EUR');

        self::assertTrue($money->abs()->equals(Money::of(100, 'EUR')));
    }

    #[Test]
    public function multiply_by_integer(): void
    {
        $money = Money::of(10, 'EUR');

        $result = $money->multiply(3);

        self::assertTrue($result->equals(Money::of(30, 'EUR')));
    }

    #[Test]
    public function multiply_by_float(): void
    {
        $money = Money::of(10, 'EUR');

        $result = $money->multiply(1.5);

        self::assertTrue($result->equals(Money::of(15, 'EUR')));
    }

    #[Test]
    public function multiply_by_string(): void
    {
        $money = Money::of(10, 'EUR');

        $result = $money->multiply('2.5');

        self::assertTrue($result->equals(Money::of(25, 'EUR')));
    }

    #[Test]
    public function multiply_by_percentage(): void
    {
        $money = Money::of(200, 'EUR');

        $result = $money->multiply(Percentage::of(50));

        self::assertTrue($result->equals(Money::of(100, 'EUR')));
    }

    #[Test]
    public function divide_by_integer(): void
    {
        $money = Money::of(100, 'EUR');

        $result = $money->divide(4);

        self::assertTrue($result->equals(Money::of(25, 'EUR')));
    }

    #[Test]
    public function divide_by_float(): void
    {
        $money = Money::of(10, 'EUR');

        $result = $money->divide(2.5);

        self::assertTrue($result->equals(Money::of(4, 'EUR')));
    }

    #[Test]
    public function divide_by_string(): void
    {
        $money = Money::of(100, 'EUR');

        $result = $money->divide('2');

        self::assertTrue($result->equals(Money::of(50, 'EUR')));
    }

    #[Test]
    public function is_zero(): void
    {
        self::assertTrue(Money::zero('EUR')->isZero());
        self::assertFalse(Money::of(1, 'EUR')->isZero());
        self::assertFalse(Money::of(-1, 'EUR')->isZero());
    }

    #[Test]
    public function is_negative(): void
    {
        self::assertTrue(Money::of(-1, 'EUR')->isNegative());
        self::assertFalse(Money::zero('EUR')->isNegative());
        self::assertFalse(Money::of(1, 'EUR')->isNegative());
    }

    #[Test]
    public function is_greater_than(): void
    {
        $bigger = Money::of(100, 'EUR');
        $smaller = Money::of(50, 'EUR');

        self::assertTrue($bigger->isGreaterThan($smaller));
        self::assertFalse($smaller->isGreaterThan($bigger));
        self::assertFalse($bigger->isGreaterThan($bigger));
    }

    #[Test]
    public function is_greater_than_rejects_currency_mismatch(): void
    {
        $eur = Money::of(100, 'EUR');
        $usd = Money::of(50, 'USD');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Currency mismatch: EUR vs USD');

        $eur->isGreaterThan($usd);
    }

    #[Test]
    public function is_greater_than_or_equal_to(): void
    {
        $bigger = Money::of(100, 'EUR');
        $smaller = Money::of(50, 'EUR');

        self::assertTrue($bigger->isGreaterThanOrEqualTo($smaller));
        self::assertTrue($bigger->isGreaterThanOrEqualTo($bigger));
        self::assertFalse($smaller->isGreaterThanOrEqualTo($bigger));
    }

    #[Test]
    public function is_greater_than_or_equal_to_rejects_currency_mismatch(): void
    {
        $eur = Money::of(100, 'EUR');
        $usd = Money::of(50, 'USD');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Currency mismatch: EUR vs USD');

        $eur->isGreaterThanOrEqualTo($usd);
    }

    #[Test]
    public function compare_to(): void
    {
        $bigger = Money::of(100, 'EUR');
        $smaller = Money::of(50, 'EUR');

        self::assertSame(1, $bigger->compareTo($smaller));
        self::assertSame(-1, $smaller->compareTo($bigger));
        self::assertSame(0, $bigger->compareTo(Money::of(100, 'EUR')));
    }

    #[Test]
    public function compare_to_rejects_currency_mismatch(): void
    {
        $eur = Money::of(100, 'EUR');
        $usd = Money::of(100, 'USD');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Currency mismatch: EUR vs USD');

        $eur->compareTo($usd);
    }

    #[Test]
    public function min_returns_smaller_value(): void
    {
        $smaller = Money::of(50, 'EUR');
        $bigger = Money::of(100, 'EUR');

        self::assertTrue(Money::min($smaller, $bigger)->equals($smaller));
        self::assertTrue(Money::min($bigger, $smaller)->equals($smaller));
    }

    #[Test]
    public function max_returns_bigger_value(): void
    {
        $smaller = Money::of(50, 'EUR');
        $bigger = Money::of(100, 'EUR');

        self::assertTrue(Money::max($smaller, $bigger)->equals($bigger));
        self::assertTrue(Money::max($bigger, $smaller)->equals($bigger));
    }

    #[Test]
    public function equals_returns_true_for_same_currency_and_amount(): void
    {
        $one = Money::of('100.5', 'EUR');
        $other = Money::of('100.50', 'EUR');

        self::assertTrue($one->equals($other));
    }

    #[Test]
    public function equals_returns_false_for_different_currency(): void
    {
        $eur = Money::of(100, 'EUR');
        $usd = Money::of(100, 'USD');

        self::assertFalse($eur->equals($usd));
    }

    #[Test]
    public function equals_returns_false_for_different_amount(): void
    {
        $one = Money::of(100, 'EUR');
        $other = Money::of(101, 'EUR');

        self::assertFalse($one->equals($other));
    }

    #[Test]
    public function round_trips_through_its_array_form(): void
    {
        $money = Money::of('12.345', 'pln');

        self::assertTrue(Money::fromArray($money->toArray())->equals($money));
        self::assertSame(['amount' => '12.3450000000', 'currencyCode' => 'PLN'], $money->toArray());
    }

    #[Test]
    public function arithmetic_is_exact_to_ten_decimal_places(): void
    {
        $tenth = Money::of('0.1', 'EUR');
        $large = Money::of('1234567.0000000001', 'EUR');

        self::assertSame('1234568.0000000001', $large->add(Money::of(1, 'EUR'))->value());
        self::assertSame('1234566.0000000001', $large->subtract(Money::of(1, 'EUR'))->value());
        self::assertSame('0.3', $tenth->multiply(3)->value());
        self::assertSame('0.3333333333', Money::of(1, 'EUR')->divide(3)->value());
        self::assertSame('0.0000000004', Money::of('0.0000000001', 'EUR')->multiply(4)->value());
        self::assertSame('-0.0000000001', Money::of('0.0000000001', 'EUR')->negate()->value());
        self::assertSame('152415.677625363', Money::of('1234567.89', 'EUR')->multiply(Percentage::of('12.34567'))->value());
    }

    #[Test]
    public function amounts_beyond_float_precision_are_compared_exactly(): void
    {
        $smaller = Money::of('12345678901234567.01', 'EUR');
        $bigger = Money::of('12345678901234567.02', 'EUR');

        self::assertSame(1, $bigger->compareTo($smaller));
        self::assertTrue($bigger->isGreaterThan($smaller));
        self::assertFalse($smaller->isGreaterThanOrEqualTo($bigger));
        self::assertFalse($smaller->equals($bigger));
    }
}
