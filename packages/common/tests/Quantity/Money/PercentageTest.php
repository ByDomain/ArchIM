<?php

declare(strict_types=1);

namespace ArchIM\Quantity\Money;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PercentageTest extends TestCase
{
    #[Test]
    public function of_accepts_integer(): void
    {
        $percentage = Percentage::of(25);

        self::assertSame('25.00000', $percentage->value());
    }

    #[Test]
    public function of_accepts_float(): void
    {
        $percentage = Percentage::of(12.5);

        self::assertSame('12.50000', $percentage->value());
    }

    #[Test]
    public function of_accepts_string(): void
    {
        $percentage = Percentage::of('33.33');

        self::assertSame('33.33000', $percentage->value());
    }

    #[Test]
    public function of_fraction_converts_decimal_to_percentage(): void
    {
        $percentage = Percentage::ofFraction(0.25);

        self::assertSame('25.00000', $percentage->value());
    }

    #[Test]
    public function zero_factory(): void
    {
        $percentage = Percentage::zero();

        self::assertSame('0.00000', $percentage->value());
        self::assertSame('0%', (string) $percentage);
    }

    #[Test]
    public function one_hundred_factory(): void
    {
        $percentage = Percentage::oneHundred();

        self::assertSame('100.00000', $percentage->value());
        self::assertSame('100%', (string) $percentage);
    }

    #[Test]
    public function constructor_rejects_negative_value(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException("Percentage can't be negative"));

        Percentage::of(-1);
    }

    #[Test]
    public function add(): void
    {
        $sum = Percentage::of(25)->add(Percentage::of(10));

        self::assertSame('35.00000', $sum->value());
    }

    #[Test]
    public function subtract(): void
    {
        $difference = Percentage::of(40)->subtract(Percentage::of(15));

        self::assertSame('25.00000', $difference->value());
    }

    #[Test]
    public function subtract_rejects_negative_result(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException("Percentage can't be negative"));

        Percentage::of(10)->subtract(Percentage::of(20));
    }

    #[Test]
    public function multiply(): void
    {
        $product = Percentage::of(50)->multiply(Percentage::of(50));

        self::assertSame('25.00000', $product->value());
    }

    #[Test]
    public function to_string_strips_trailing_zeros(): void
    {
        self::assertSame('25%', (string) Percentage::of(25));
        self::assertSame('12.5%', (string) Percentage::of(12.5));
    }

    #[Test]
    public function of_fraction_keeps_five_decimal_places_of_a_percentage(): void
    {
        self::assertSame('12.34567', Percentage::ofFraction(0.1234567)->value());
    }

    #[Test]
    public function the_smallest_negative_value_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Percentage::of('-0.00001');
    }
}
