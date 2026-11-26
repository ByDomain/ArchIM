<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Relationship;

use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Validity;

/**
 * What the defining policies need to know about the products and the relationships already defined. In a deployment
 * it reads the read models of Product, written in the command's transaction; two concurrent additions can still close
 * a cycle (accepted, see the Product card).
 */
interface ProductGraph
{
    /**
     * The product's definition is published for some time within `validity`: its published period, from the first
     * version's `validFrom` until the withdrawal (exclusive; open while not withdrawn), overlaps `validity`.
     */
    public function isPublishedDuring(ProductIdentifier $product, Validity $validity): bool;

    /** A chain of relationships of `type` leads from `from` to `to`, each valid at some time within `validity`. */
    public function leadsTo(ProductIdentifier $from, ProductIdentifier $to, ProductRelationshipType $type, Validity $validity): bool;

    /** Relationships `from TYPE to` (in either direction for a symmetric type) whose validity overlaps `validity`. */
    public function overlapping(ProductIdentifier $from, ProductIdentifier $to, ProductRelationshipType $type, Validity $validity): int;

    /** Relationships of `type` going out of `product` whose validity overlaps `validity`. */
    public function outgoing(ProductIdentifier $product, ProductRelationshipType $type, Validity $validity): int;

    /**
     * Relationships from or to `product` that are still valid at `at` and started before it.
     *
     * @return list<\ByDomain\ArchIM\Product\PublishedLanguage\ProductRelationshipId>
     */
    public function stillValidAt(ProductIdentifier $product, \DateTimeImmutable $at): array;
}
