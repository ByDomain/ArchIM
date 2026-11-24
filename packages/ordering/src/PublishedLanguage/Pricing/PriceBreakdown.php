<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Pricing;

use Assert\Assertion;
use ByDomain\ArchIM\Quantity\Money\Money;

/**
 * One component of a computed price. `role` (for example base, discount, tax) and `attributes` are the pricing result
 * as recorded: Ordering carries them and never interprets them, so they are plain values here, not Pricing's types.
 */
final readonly class PriceBreakdown
{
    /** @var list<PriceBreakdown> */
    public array $children;

    /** @var array<string, mixed> */
    public array $attributes;

    /**
     * @param PriceBreakdown[] $children
     * @param array<string, mixed> $attributes JSON values only; keys sorted, so equal attributes compare equal after a JSON round trip
     */
    public function __construct(
        public string $componentName,
        public Money $unitPrice,
        public Money $totalPrice,
        array $children = [],
        public ?string $role = null,
        array $attributes = [],
    ) {
        Assertion::notBlank(trim($componentName), 'Price component name must not be empty');
        Assertion::true($role === null || trim($role) !== '', 'Price component role must not be empty');
        $this->children = array_values($children);
        $this->attributes = self::canonical($attributes);
        json_encode($this->attributes, \JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $item */
    public static function fromArray(array $item): self
    {
        return new self(
            $item['componentName'],
            Money::fromArray($item['unitPrice']),
            Money::fromArray($item['totalPrice']),
            array_map(self::fromArray(...), $item['children'] ?? []),
            $item['role'] ?? null,
            $item['attributes'] ?? [],
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'componentName' => $this->componentName,
            'role' => $this->role,
            'attributes' => $this->attributes,
            'unitPrice' => $this->unitPrice->toArray(),
            'totalPrice' => $this->totalPrice->toArray(),
            'children' => array_map(static fn(self $child): array => $child->toArray(), $this->children),
        ];
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<array-key, mixed>
     */
    private static function canonical(array $values): array
    {
        if (!array_is_list($values)) {
            ksort($values, \SORT_STRING);
        }

        return array_map(static fn(mixed $value): mixed => \is_array($value) ? self::canonical($value) : $value, $values);
    }
}
