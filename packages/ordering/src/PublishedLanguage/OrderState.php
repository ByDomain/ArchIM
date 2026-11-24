<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Assert\Assertion;

final readonly class OrderState
{
    /** @param Issue[] $issues checked to be a list */
    public function __construct(
        public OrderStatus $status,
        public array $issues = [],
    ) {
        Assertion::true(array_is_list($issues), 'Order issues must be a list');
        Assertion::allIsInstanceOf($issues, Issue::class);
    }

    public function isFulfilled(): bool
    {
        return $this->status === OrderStatus::FULFILLED;
    }

    public function isActive(): bool
    {
        return OrderStatuses::active()->contains($this->status);
    }

    /** A failed order is a cancelled order with an ERROR issue; there is no separate failed status. */
    public function isFailed(): bool
    {
        return $this->status === OrderStatus::CANCELLED && array_any($this->issues, static fn(Issue $issue): bool => $issue->isError());
    }
}
