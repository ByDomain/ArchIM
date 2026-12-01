<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\Command;

use Assert\Assertion;
use ByDomain\ArchIM\Crm\Consent\ConsentChannel;
use ByDomain\ArchIM\Crm\Consent\ConsentPurpose;
use ByDomain\ArchIM\Crm\Consent\ConsentTerms;
use ByDomain\ArchIM\Crm\PublishedLanguage\ConsentId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Modelling\Attribute\TargetIdentifier;

/**
 * The person allows communication for the purpose through the channel, on the terms. Given again with other terms, the
 * new terms apply from their `validFrom`; given again with the same terms, nothing changes.
 */
final readonly class GiveConsent
{
    #[TargetIdentifier]
    public ConsentId $consentId;

    public function __construct(
        public PartyId $person,
        public ConsentPurpose $purpose,
        public ConsentChannel $channel,
        public ConsentTerms $terms,
        public \DateTimeImmutable $givenAt,
    ) {
        Assertion::same($givenAt->getOffset(), 0, 'A consent is given at a moment in UTC');
        $this->consentId = ConsentId::of($person, $purpose, $channel);
    }
}
