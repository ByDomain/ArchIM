<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\PublishedLanguage\Command;

use ByDomain\ArchIM\Catalog\Entry\WithdrawalReason;
use ByDomain\ArchIM\Catalog\PublishedLanguage\CatalogEntryId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** The entry is no longer offered from `withdrawnFrom` (a business date, possibly ahead) on. */
final readonly class WithdrawCatalogEntry
{
    public function __construct(
        #[TargetIdentifier]
        public CatalogEntryId $entryId,
        public \DateTimeImmutable $withdrawnFrom,
        public WithdrawalReason $reason,
        public \DateTimeImmutable $withdrawnAt,
    ) {}
}
