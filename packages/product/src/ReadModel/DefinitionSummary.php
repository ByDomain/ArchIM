<?php

declare(strict_types=1);

namespace ArchIM\Product\ReadModel;

use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\ProductKind;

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
