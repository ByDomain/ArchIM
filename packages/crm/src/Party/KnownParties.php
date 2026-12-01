<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Party;

use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;

/**
 * CRM's knowledge of the parties Party registered, from Party's public events (`Infrastructure\Party\CrmParties`):
 * eventually consistent, so an interaction or a consent of a party registered a moment ago may be refused until the
 * event arrives.
 */
interface KnownParties
{
    public function isKnown(PartyId $party): bool;

    /** Known and a person: consents are given by persons only. */
    public function isPerson(PartyId $party): bool;
}
