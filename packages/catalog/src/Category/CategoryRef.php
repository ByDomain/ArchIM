<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\Category;

use ByDomain\ArchIM\Catalog\Entry\Channel;

/** An entry's place in the category tree of one of its channels. */
final readonly class CategoryRef implements \Stringable
{
    public function __construct(
        public Channel $channel,
        public CategoryId $category,
    ) {}

    public function __toString(): string
    {
        return $this->channel . '/' . $this->category;
    }
}
