<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Pricing;

use Assert\Assertion;
use ByDomain\ArchIM\Quantity\Money\Money;

final class OrderLinePricings
{
    /** ISO 8601 with microseconds, as in the public events. */
    public const string DATE_FORMAT = 'Y-m-d\TH:i:s.uP';

    /** @param array<string, mixed> $pricing the shape of `OrderLinePricing::toArray()` */
    public static function fromArray(array $pricing): OrderLinePricing
    {
        Assertion::keyExists($pricing, 'type', 'Order line pricing must have a type');

        return match ($pricing['type']) {
            NotPricedYet::TYPE => new NotPricedYet(),
            CalculatedPricing::TYPE => new CalculatedPricing(
                Money::fromArray($pricing['unitPrice']),
                Money::fromArray($pricing['totalPrice']),
                new \DateTimeImmutable($pricing['pricedAt']),
                array_map(PriceBreakdown::fromArray(...), $pricing['breakdownItems'] ?? []),
            ),
            EstimatedPricing::TYPE => new EstimatedPricing(
                Money::fromArray($pricing['unitPrice']),
                Money::fromArray($pricing['totalPrice']),
                new \DateTimeImmutable($pricing['pricedAt']),
                array_map(PriceBreakdown::fromArray(...), $pricing['breakdownItems'] ?? []),
            ),
            ArbitraryPricing::TYPE => new ArbitraryPricing(
                Money::fromArray($pricing['unitPrice']),
                Money::fromArray($pricing['totalPrice']),
                $pricing['reason'],
                new \DateTimeImmutable($pricing['pricedAt']),
            ),
            default => throw new \InvalidArgumentException('Unknown order line pricing type: ' . $pricing['type']),
        };
    }
}
