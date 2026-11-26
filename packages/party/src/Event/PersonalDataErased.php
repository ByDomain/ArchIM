<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Event;

use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

/**
 * The person's personal data was erased on request: from now on the person has no personal data and no registered
 * identifiers, and what earlier events of the person carried can no longer be read (its key was forgotten).
 */
#[NamedEvent(self::NAME)]
final readonly class PersonalDataErased
{
    public const string NAME = 'party.personal_data_erased';

    public function __construct(
        public PartyId $partyId,
        public \DateTimeImmutable $erasedAt,
    ) {}
}
