<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\PublicEvent;

use ByDomain\ArchIM\Messaging\Republication\RepublishableHistory;
use ByDomain\ArchIM\Party\Addresses;
use ByDomain\ArchIM\Party\Capabilities;
use ByDomain\ArchIM\Party\Party;
use ByDomain\ArchIM\Party\PartyRelationship;
use ByDomain\ArchIM\Party\PublishedLanguage\RepublishablePublicEvents;

/**
 * Party's history for a consumer deployed after Party published (ADR 0010): parties first, then what refers to them;
 * erased personal data is read as erased (ADR 0008). The runtime registers `republishable()` as the
 * `RepublishableHistory` service.
 */
final class PartyHistory
{
    public static function republishable(): RepublishableHistory
    {
        return new RepublishableHistory(
            [Party::STREAM, Addresses::STREAM, Capabilities::STREAM, PartyRelationship::STREAM],
            new PartyPublicEventTranslator(),
            RepublishablePublicEvents::PUBLIC_EVENTS,
        );
    }
}
