<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\ReadModel;

use ByDomain\ArchIM\Catalog\Entry\Channel;

/** The published entries of `channel`, valid and not withdrawn at the moment `at`, that are not complete for it then. */
final readonly class FindIncompleteEntries
{
    public function __construct(
        public Channel $channel,
        public \DateTimeImmutable $at,
    ) {}
}
