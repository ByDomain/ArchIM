<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Pricing;

use ByDomain\ArchIM\Quantity\Money\Money;

final readonly class NotPricedYet implements OrderLinePricing
{
    public const string TYPE = 'NotPricedYet';

    public function toArray(): array
    {
        return ['type' => self::TYPE, 'isDefinitive' => false];
    }

    public function unit(): Money
    {
        throw new \LogicException('Order line has not been priced yet');
    }

    public function total(): Money
    {
        throw new \LogicException('Order line has not been priced yet');
    }

    public function breakdown(): array
    {
        return [];
    }

    public function isDefinitive(): bool
    {
        return false;
    }

    public function type(): string
    {
        return self::TYPE;
    }

    public function equals(OrderLinePricing $other): bool
    {
        return $other->type() === self::TYPE;
    }
}
