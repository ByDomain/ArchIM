<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\ProductKind;

/** A definition with its version valid at the moment asked about. */
final readonly class DefinitionSummary
{
    public function __construct(
        public ProductIdentifier $productId,
        public ProductKind $kind,
        public string $name,
        public int $versionNumber,
        public \DateTimeImmutable $validFrom,
        public ?\DateTimeImmutable $validTo,
    ) {}
}
