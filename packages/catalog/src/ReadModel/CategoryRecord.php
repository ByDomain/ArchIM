<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\ReadModel;

use ByDomain\ArchIM\Catalog\Category\CategoryId;

/** A category shown at the moment asked about; `name` is null when it has no name in the locale asked about. */
final readonly class CategoryRecord
{
    public function __construct(
        public CategoryId $id,
        public ?CategoryId $parent,
        public ?string $name,
    ) {}
}
