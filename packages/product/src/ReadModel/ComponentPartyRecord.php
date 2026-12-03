<?php

declare(strict_types=1);

namespace ArchIM\Product\ReadModel;

use ArchIM\Product\PartyLink\ProductPartyRole;
use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\PublishedLanguage\PartyId;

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
