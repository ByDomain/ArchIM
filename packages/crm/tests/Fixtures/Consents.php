<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Fixtures;

use ByDomain\ArchIM\Crm\Consent\ConsentChannel;
use ByDomain\ArchIM\Crm\Consent\ConsentPurpose;
use ByDomain\ArchIM\Crm\Consent\ConsentSource;
use ByDomain\ArchIM\Crm\Consent\ConsentTerms;
use ByDomain\ArchIM\Crm\Consent\LegalBasis;
use ByDomain\ArchIM\Crm\Consent\SourceKind;
use ByDomain\ArchIM\Crm\PublishedLanguage\Command\GiveConsent;
use ByDomain\ArchIM\Crm\PublishedLanguage\Command\WithdrawConsent;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;

/** Consents for tests: a newsletter by email, signed up through a web form. */
final class Consents
{
    public static function newsletter(PartyId $person, string $from = '2026-12-01T10:00:00+00:00', ?string $until = null, string $detail = 'Formularz zapisu, IP 203.0.113.7', LegalBasis $basis = LegalBasis::CONSENT, string $channel = 'email'): GiveConsent
    {
        return new GiveConsent(
            $person,
            ConsentPurpose::of('newsletter'),
            ConsentChannel::of($channel),
            new ConsentTerms($basis, new \DateTimeImmutable($from), $until === null ? null : new \DateTimeImmutable($until), new ConsentSource(SourceKind::of('web-form'), $detail)),
            new \DateTimeImmutable($from),
        );
    }

    public static function withdrawNewsletter(PartyId $person, string $at = '2026-12-15T08:30:00+00:00', string $channel = 'email'): WithdrawConsent
    {
        return new WithdrawConsent($person, ConsentPurpose::of('newsletter'), ConsentChannel::of($channel), new \DateTimeImmutable($at));
    }
}
