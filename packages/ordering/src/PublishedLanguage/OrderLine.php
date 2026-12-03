<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage;

use ArchIM\Ordering\PublishedLanguage\Pricing\NotPricedYet;
use ArchIM\Ordering\PublishedLanguage\Pricing\OrderLinePricing;
use ArchIM\Ordering\PublishedLanguage\Pricing\OrderLinePricings;
use ArchIM\Quantity\Quantity;
use Assert\Assertion;

/**
 * A line of an order: a product (a leaf product type or a package), a quantity, the specification the orderer chose,
 * the parties of the line when they differ from the order's, and the price snapshot.
 *
 * `productId` is the product identifier of the Product module, kept as text: Ordering does not depend on Product.
 */
final readonly class OrderLine
{
    /** @var list<PartyInOrder> */
    public array $parties;

    public OrderLinePricing $pricing;

    /** @param PartyInOrder[] $parties */
    public function __construct(
        public OrderLineId $id,
        public string $productId,
        public Quantity $quantity,
        public OrderLineSpecification $specification,
        array $parties = [],
        ?OrderLinePricing $pricing = null,
    ) {
        Assertion::notBlank(trim($productId), 'Product id of an order line must not be empty');
        Assertion::allIsInstanceOf($parties, PartyInOrder::class);

        $this->parties = array_values($parties);
        $this->pricing = $pricing ?? new NotPricedYet();
    }

    public function hasLineLevelParties(): bool
    {
        return $this->parties !== [];
    }

    /** @param array<string, mixed> $line */
    public static function fromArray(array $line): self
    {
        return new self(
            OrderLineId::ofString($line['id']),
            $line['productId'],
            Quantity::fromArray($line['quantity']),
            new OrderLineSpecification($line['specification']),
            array_map(PartyInOrder::fromArray(...), $line['parties']),
            OrderLinePricings::fromArray($line['pricing']),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => (string) $this->id,
            'productId' => $this->productId,
            'quantity' => $this->quantity->toArray(),
            'specification' => $this->specification->attributes,
            'parties' => array_map(static fn(PartyInOrder $party): array => $party->toArray(), $this->parties),
            'pricing' => $this->pricing->toArray(),
        ];
    }
}
