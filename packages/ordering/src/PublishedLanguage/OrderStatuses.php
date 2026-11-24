<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

final readonly class OrderStatuses
{
    /** @param list<string> $values */
    public function __construct(public array $values) {}

    public static function of(OrderStatus ...$statuses): self
    {
        return new self(array_values(array_map(static fn(OrderStatus $status): string => $status->value, $statuses)));
    }

    public static function active(): self
    {
        return self::of(OrderStatus::DRAFT, OrderStatus::CONFIRMED, OrderStatus::PENDING_ALLOCATION, OrderStatus::PROCESSING);
    }

    public function contains(OrderStatus $status): bool
    {
        return \in_array($status->value, $this->values, true);
    }

    public function isEmpty(): bool
    {
        return $this->values === [];
    }
}
