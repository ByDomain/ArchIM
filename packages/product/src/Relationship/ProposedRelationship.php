<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Relationship;

use Assert\Assertion;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Quantity\Quantity;
use ByDomain\ArchIM\Validity;

/** A relationship asked for, before the defining policies allow it. */
final readonly class ProposedRelationship
{
    public function __construct(
        public ProductIdentifier $from,
        public ProductIdentifier $to,
        public ProductRelationshipType $type,
        public ?Quantity $quantity,
        public Validity $validity,
    ) {
        if ($type->requiresQuantity()) {
            Assertion::notNull($quantity, $type->value . ' needs the quantity of the component');
            Assertion::true(bccomp($quantity->amount, '0', 10) > 0, 'The quantity of a component must be positive');
        } else {
            Assertion::null($quantity, $type->value . ' has no quantity');
        }
    }
}
