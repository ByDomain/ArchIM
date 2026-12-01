<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Distributed;

use ByDomain\ArchIM\Messaging\Reply\ReplyTo;
use ByDomain\ArchIM\Party\PublishedLanguage\Distributed\PartyCommandOutcome;

/** An outcome waiting on `party.replies` to be sent to its address. */
final readonly class PendingReply
{
    public function __construct(
        public ReplyTo $replyTo,
        public PartyCommandOutcome $outcome,
    ) {}
}
