<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Pricing;

use ByDomain\ArchIM\Quantity\Money\Money;

final readonly class CalculatedPricing implements OrderLinePricing
{
    public const string TYPE = 'CalculatedPricing';

    /** @var list<PriceBreakdown> */
    public array $breakdownItems;

    /**
     * @param \DateTimeImmutable $pricedAt the moment the price comes from (the orderer's pricing decision); it holds
     *                                     even if the pricing rules change later
     * @param PriceBreakdown[] $breakdown
     */
    public function __construct(
        public Money $unitPrice,
        public Money $totalPrice,
        public \DateTimeImmutable $pricedAt,
        array $breakdown = [],
    ) {
        $this->breakdownItems = array_values($breakdown);
    }

    public function toArray(): array
    {
        return [
            'type' => self::TYPE,
            'isDefinitive' => $this->isDefinitive(),
            'unitPrice' => $this->unitPrice->toArray(),
            'totalPrice' => $this->totalPrice->toArray(),
            'pricedAt' => $this->pricedAt->format(OrderLinePricings::DATE_FORMAT),
            'breakdownItems' => array_map(static fn(PriceBreakdown $item): array => $item->toArray(), $this->breakdownItems),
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
        return $this->breakdownItems;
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
