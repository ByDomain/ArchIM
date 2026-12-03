<?php

declare(strict_types=1);

namespace ArchIM\Party\Event;

use ArchIM\Party\Person\PersonalData;
use ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class PersonalDataUpdated
{
    public const string NAME = 'party.personal_data_updated';

    public function __construct(
        public PartyId $partyId,
        public PersonalData $personalData,
        public \DateTimeImmutable $updatedAt,
    ) {}
}
