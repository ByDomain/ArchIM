<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Infrastructure\PublicEvent;

use ByDomain\ArchIM\Crm\Consent;
use ByDomain\ArchIM\Crm\Interaction;
use ByDomain\ArchIM\Crm\Lead;
use ByDomain\ArchIM\Crm\Opportunity;
use ByDomain\ArchIM\Crm\PublishedLanguage\RepublishablePublicEvents;
use ByDomain\ArchIM\Messaging\Republication\RepublishableHistory;

/** CRM's history for a consumer deployed after CRM published (ADR 0010). The runtime registers `republishable()`. */
final class CrmHistory
{
    public static function republishable(): RepublishableHistory
    {
        return new RepublishableHistory([Interaction::STREAM, Consent::STREAM, Opportunity::STREAM, Lead::STREAM], new CrmPublicEventTranslator(), RepublishablePublicEvents::PUBLIC_EVENTS);
    }
}
