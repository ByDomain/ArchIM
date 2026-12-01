<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Event;

use ByDomain\ArchIM\Crm\Consent\ConsentChannel;
use ByDomain\ArchIM\Crm\Consent\ConsentPurpose;
use ByDomain\ArchIM\Crm\PublishedLanguage\ConsentId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\NamedEvent;

#[NamedEvent(self::NAME)]
final readonly class ConsentWithdrawn
{
    public const string NAME = 'crm.consent_withdrawn';

    public function __construct(
        public ConsentId $consentId,
        public PartyId $person,
        public ConsentPurpose $purpose,
        public ConsentChannel $channel,
        public \DateTimeImmutable $withdrawnAt,
    ) {}
}
