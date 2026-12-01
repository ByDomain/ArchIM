<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Interaction;

use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;

/**
 * CRM's knowledge of the parties Party registered, from Party's public events (`Infrastructure\Party\CrmParties`):
 * eventually consistent, so an interaction with a party registered a moment ago may be refused until the event arrives.
 */
interface KnownParties
{
    public function isKnown(PartyId $party): bool;
}
