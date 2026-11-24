<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Pricing;

use ByDomain\ArchIM\Quantity\Money\Money;

/** A price set by hand, with the reason and the moment it was agreed; definitive. */
final readonly class ArbitraryPricing implements OrderLinePricing
{
    public const string TYPE = 'ArbitraryPricing';

    public function __construct(
        public Money $unitPrice,
        public Money $totalPrice,
        public string $reason,
        public \DateTimeImmutable $pricedAt,
    ) {}

    public function toArray(): array
    {
        return [
            'type' => self::TYPE,
            'isDefinitive' => true,
            'unitPrice' => $this->unitPrice->toArray(),
            'totalPrice' => $this->totalPrice->toArray(),
            'reason' => $this->reason,
            'pricedAt' => $this->pricedAt->format(OrderLinePricings::DATE_FORMAT),
        ];
    }

    public function unit(): Money
    {
        return $this->unitPrice;
    }

    public function total(): Money
    {
        return $this->totalPrice;
    }

    public function breakdown(): array
    {
        return [];
    }

    public function isDefinitive(): bool
    {
        return true;
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function equals(OrderLinePricing $other): bool
    {
        return $other->type() === self::TYPE && $other->toArray() === $this->toArray();
    }
}
