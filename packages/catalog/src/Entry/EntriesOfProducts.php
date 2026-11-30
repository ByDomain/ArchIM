<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\Entry;

use ByDomain\ArchIM\Catalog\PublishedLanguage\CatalogEntryId;
use ByDomain\ArchIM\Catalog\PublishedLanguage\ProductId;

/** The entries of a definition, read from the entries' read model. */
interface EntriesOfProducts
{
    /** @return list<CatalogEntryId> entries offering `$product` (drafts included) that are not withdrawn */
    public function notWithdrawn(ProductId $product): array;
}
