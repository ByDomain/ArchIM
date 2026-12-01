<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\ReadModel;

use ByDomain\ArchIM\Crm\PublishedLanguage\InteractionId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;

/**
 * An interaction on a timeline. `subject` and `notes` are null once the person it is about was erased; the parties are
 * ids, their names stay in Party.
 */
final readonly class TimelineEntry
{
    /** @param list<array{party: string, role: string}> $participants */
    public function __construct(
        public InteractionId $interactionId,
        public PartyId $about,
        public string $kind,
        public \DateTimeImmutable $occurredAt,
        public array $participants,
        public ?string $subject,
        public ?string $notes,
    ) {}
}
