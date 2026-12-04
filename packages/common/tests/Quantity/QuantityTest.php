<?php

declare(strict_types=1);

namespace ArchIM\Quantity;

use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QuantityTest extends TestCase
{
    #[Test]
    public function adds_quantities_of_the_same_unit(): void
    {
        $sum = Quantity::of('1.5', Unit::kilograms())->add(Quantity::of(2, Unit::kilograms()));

        self::assertTrue($sum->equals(Quantity::of('3.5', Unit::kilograms())));
    }

    #[Test]
    public function multiplies_a_component_quantity(): void
    {
        $perAssembly = Quantity::of(4, Unit::pieces());

        self::assertTrue($perAssembly->multiply(3)->equals(Quantity::of(12, Unit::pieces())));
    }

    #[Test]
    public function refuses_to_add_different_units(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Quantity::of(1, Unit::kilograms())->add(Quantity::of(1, Unit::liters()));
    }

    #[Test]
    public function refuses_a_negative_amount(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Quantity::of(-1, Unit::pieces());
    }

    #[Test]
    public function refuses_a_blank_unit_symbol(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Unit::of(' ', 'pieces');
    }

    #[Test]
    public function round_trips_through_its_array_form(): void
    {
        $quantity = Quantity::of('2.5', Unit::kilograms());

        self::assertTrue(Quantity::fromArray($quantity->toArray())->equals($quantity));
    }

    #[Test]
    public function a_zero_amount_is_accepted(): void
    {
        self::assertTrue(Quantity::of(0, Unit::pieces())->equals(Quantity::of('0.0', Unit::pieces())));
    }

    #[Test]
    public function refuses_an_amount_that_is_not_a_number(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Amount must be numeric');

        Quantity::of('two', Unit::pieces());
    }

    #[Test]
    public function arithmetic_is_exact_to_ten_decimal_places(): void
    {
        self::assertSame('0.3000000000', Quantity::of('0.1', Unit::liters())->add(Quantity::of('0.2', Unit::liters()))->amount);
        self::assertSame('0.3000000000', Quantity::of('0.1', Unit::liters())->multiply(3)->amount);
        self::assertFalse(Quantity::of('12345678901234567.1', Unit::liters())->equals(Quantity::of('12345678901234567.2', Unit::liters())));
    }

    #[Test]
    public function the_same_amount_in_another_unit_is_not_equal(): void
    {
        self::assertFalse(Quantity::of(1, Unit::kilograms())->equals(Quantity::of(1, Unit::liters())));
        self::assertFalse(Unit::of('t', 'tonnes')->equals(Unit::of('t', 'tons')));
        self::assertFalse(Unit::of('t', 'tonnes')->equals(Unit::of('T', 'tonnes')));
    }

    #[Test]
    public function refuses_a_blank_unit_name(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unit name cannot be blank');

        Unit::of('pcs', ' ');
    }
}
