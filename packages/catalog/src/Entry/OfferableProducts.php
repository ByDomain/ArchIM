<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\Entry;

use ByDomain\ArchIM\Catalog\PublishedLanguage\ProductId;
use ByDomain\ArchIM\Validity;

/**
 * Catalog's knowledge of Product's definitions, from Product's public events (`Infrastructure\Product\CatalogProducts`):
 * eventually consistent, so an entry for a definition published a moment ago may be refused until the event arrives.
 */
interface OfferableProducts
{
    /** Whether a version of the definition is valid at some moment of `$validity` (published, not yet withdrawn). */
    public function isPublishedDuring(ProductId $product, Validity $validity): bool;

    /** The moment from which no version of the definition is valid (exclusive), once Product withdrew it. */
    public function withdrawnFrom(ProductId $product): ?\DateTimeImmutable;
}
