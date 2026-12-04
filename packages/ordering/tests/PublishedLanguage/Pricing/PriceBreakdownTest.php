<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage\Pricing;

use ArchIM\Quantity\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PriceBreakdownTest extends TestCase
{
    #[Test]
    public function attributes_are_kept_with_keys_sorted_at_every_level_and_lists_in_their_order(): void
    {
        $item = new PriceBreakdown('labour', Money::of('1', 'PLN'), Money::of('1', 'PLN'), attributes: ['rate' => 'standard', 'discounts' => ['volume' => '5', 'loyalty' => '2'], 'hours' => [3, 1]]);

        self::assertSame(['discounts' => ['loyalty' => '2', 'volume' => '5'], 'hours' => [3, 1], 'rate' => 'standard'], $item->attributes);
    }

    #[Test]
    public function children_are_a_list(): void
    {
        $child = new PriceBreakdown('travel', Money::of('1', 'PLN'), Money::of('1', 'PLN'));

        self::assertSame([$child], new PriceBreakdown('labour', Money::of('1', 'PLN'), Money::of('1', 'PLN'), ['travel' => $child])->children);
    }

    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function malformed_component_provider(): iterable
    {
        yield 'blank name' => [static fn() => new PriceBreakdown(' ', Money::of('1', 'PLN'), Money::of('1', 'PLN')), 'Price component name must not be empty'];
        yield 'blank role' => [static fn() => new PriceBreakdown('labour', Money::of('1', 'PLN'), Money::of('1', 'PLN'), role: ' '), 'Price component role must not be empty'];
    }

    /** @param \Closure(): mixed $make */
    #[Test]
    #[DataProvider('malformed_component_provider')]
    public function a_component_is_named_and_its_role_is_not_blank(\Closure $make, string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        $make();
    }

    #[Test]
    public function the_attributes_of_a_component_are_json(): void
    {
        $this->expectException(\JsonException::class);
        new PriceBreakdown('labour', Money::of('1', 'PLN'), Money::of('1', 'PLN'), attributes: ['rate' => \NAN]);
    }

    #[Test]
    public function only_a_calculated_or_arbitrary_price_is_definitive(): void
    {
        $at = new \DateTimeImmutable('2026-11-24T09:00:00+00:00');
        $calculated = new CalculatedPricing(Money::of('1', 'PLN'), Money::of('2', 'PLN'), $at);
        $estimated = new EstimatedPricing(Money::of('1', 'PLN'), Money::of('2', 'PLN'), $at);
        $arbitrary = new ArbitraryPricing(Money::of('1', 'PLN'), Money::of('2', 'PLN'), 'negotiated', $at);
        $none = new NotPricedYet();

        self::assertSame([true, false, true, false], [$calculated->isDefinitive(), $estimated->isDefinitive(), $arbitrary->isDefinitive(), $none->isDefinitive()]);
        self::assertSame([true, false, true, false], [$calculated->toArray()['isDefinitive'], $estimated->toArray()['isDefinitive'], $arbitrary->toArray()['isDefinitive'], $none->toArray()['isDefinitive']]);
    }

    #[Test]
    public function a_pricing_equals_only_one_of_its_type_with_the_same_prices(): void
    {
        $at = new \DateTimeImmutable('2026-11-24T09:00:00+00:00');
        $calculated = new CalculatedPricing(Money::of('1', 'PLN'), Money::of('2', 'PLN'), $at);
        $estimated = new EstimatedPricing(Money::of('1', 'PLN'), Money::of('2', 'PLN'), $at);
        $arbitrary = new ArbitraryPricing(Money::of('1', 'PLN'), Money::of('2', 'PLN'), 'negotiated', $at);

        self::assertFalse($calculated->equals(new CalculatedPricing(Money::of('1', 'PLN'), Money::of('3', 'PLN'), $at)));
        self::assertFalse($estimated->equals(new EstimatedPricing(Money::of('1', 'PLN'), Money::of('3', 'PLN'), $at)));
        self::assertFalse($arbitrary->equals(new ArbitraryPricing(Money::of('1', 'PLN'), Money::of('2', 'PLN'), 'agreed', $at)));
        self::assertFalse($calculated->equals($estimated));
        self::assertFalse($estimated->equals($calculated));
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function unknown_pricing_provider(): iterable
    {
        yield 'no type' => [[], 'Order line pricing must have a type'];
        yield 'unknown type' => [['type' => 'guessed'], 'Unknown order line pricing type: guessed'];
    }

    /** @param array<string, mixed> $pricing */
    #[Test]
    #[DataProvider('unknown_pricing_provider')]
    public function a_pricing_in_an_unknown_shape_is_refused(array $pricing, string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        OrderLinePricings::fromArray($pricing);
    }
}
