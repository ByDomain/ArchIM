<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Crm\Consent\ConsentChannel;
use ByDomain\ArchIM\Crm\Consent\ConsentPurpose;
use ByDomain\ArchIM\Crm\PublishedLanguage\ConsentId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/** The person withdraws the consent from `withdrawnAt` on; its history stays. Withdrawing it again changes nothing. */
final readonly class WithdrawConsent
{
    #[TargetIdentifier]
    public ConsentId $consentId;

    public function __construct(
        public PartyId $person,
        public ConsentPurpose $purpose,
        public ConsentChannel $channel,
        public \DateTimeImmutable $withdrawnAt,
    ) {
        Assertion::same($withdrawnAt->getOffset(), 0, 'A consent is withdrawn at a moment in UTC');
        $this->consentId = ConsentId::of($person, $purpose, $channel);
    }
}
