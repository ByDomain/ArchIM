<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\PublishedLanguage\PartyId;

/**
 * `party` is the `role` of `component`, a component of the assembly asked about at `level` (1 is a direct component),
 * used in `assembly`.
 */
final readonly class ComponentPartyRecord
{
    public function __construct(
        public ProductIdentifier $component,
        public ProductIdentifier $assembly,
        public int $level,
        public ProductPartyRole $role,
        public PartyId $party,
    ) {}
}
