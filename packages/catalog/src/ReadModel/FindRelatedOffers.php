<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\ReadModel;

use ByDomain\ArchIM\Catalog\Entry\Channel;
use ByDomain\ArchIM\Catalog\Entry\Locale;
use ByDomain\ArchIM\Catalog\PublishedLanguage\ProductId;

/**
 * The offers of `channel` in `locale` at the moment `at` whose definitions Product relates to `product` then: hints on
 * an offer (complements, upgrades, accessories, spare parts), or the replacements of a withdrawn definition.
 */
final readonly class FindRelatedOffers
{
    public function __construct(
        public ProductId $product,
        public Channel $channel,
        public Locale $locale,
        public \DateTimeImmutable $at,
    ) {}
}
