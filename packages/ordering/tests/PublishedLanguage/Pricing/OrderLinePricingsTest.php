<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Pricing;

use ByDomain\ArchIM\Quantity\Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OrderLinePricingsTest extends TestCase
{
    /** @return iterable<string, array{OrderLinePricing}> */
    public static function pricing_provider(): iterable
    {
        $at = new \DateTimeImmutable('2026-11-24T09:00:00.123456+01:00');
        $breakdown = [new PriceBreakdown('labour', Money::of('100', 'PLN'), Money::of('200', 'PLN'), [new PriceBreakdown('travel', Money::of('10', 'PLN'), Money::of('20', 'PLN'))], 'base', ['rate' => 'standard'])];

        yield 'not priced yet' => [new NotPricedYet()];
        yield 'calculated' => [new CalculatedPricing(Money::of('120', 'PLN'), Money::of('240', 'PLN'), $at, $breakdown)];
        yield 'estimated' => [new EstimatedPricing(Money::of('120', 'PLN'), Money::of('240', 'PLN'), $at, $breakdown)];
        yield 'arbitrary' => [new ArbitraryPricing(Money::of('150000', 'PLN'), Money::of('150000', 'PLN'), 'negotiated with the customer', $at)];
    }

    #[Test]
    #[DataProvider('pricing_provider')]
    public function every_pricing_survives_its_array_form_with_the_moment_it_comes_from(OrderLinePricing $pricing): void
    {
        $restored = OrderLinePricings::fromArray(json_decode(json_encode($pricing->toArray(), \JSON_THROW_ON_ERROR), true));

        self::assertEquals($pricing, $restored);
        self::assertTrue($pricing->equals($restored));
    }

    #[Test]
    public function the_moment_of_pricing_keeps_its_time_zone_and_microseconds(): void
    {
        $pricing = new CalculatedPricing(Money::of('1', 'PLN'), Money::of('1', 'PLN'), new \DateTimeImmutable('2026-11-24T09:00:00.123456+01:00'));

        self::assertSame('2026-11-24T09:00:00.123456+01:00', $pricing->toArray()['pricedAt']);
    }
}
