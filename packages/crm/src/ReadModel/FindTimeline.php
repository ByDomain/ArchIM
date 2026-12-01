<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\ReadModel;

use Assert\Assertion;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;

/** The interactions `party` is about or took part in, latest first, up to `limit`, before `before` when given. */
final readonly class FindTimeline
{
    public function __construct(
        public PartyId $party,
        public int $limit = 50,
        public ?\DateTimeImmutable $before = null,
    ) {
        Assertion::range($limit, 1, 500, 'A timeline is read 1 to 500 interactions at a time');
    }
}
