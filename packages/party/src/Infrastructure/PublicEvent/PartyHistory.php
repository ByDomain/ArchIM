<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure\PublicEvent;

use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\Party\Addresses;
use ArchIM\Party\Capabilities;
use ArchIM\Party\Party;
use ArchIM\Party\PartyRelationship;
use ArchIM\Party\PublishedLanguage\RepublishablePublicEvents;

/**
 * Party's history for a consumer deployed after Party published (ADR 0010): parties first, then what refers to them;
 * erased personal data is read as erased (ADR 0008). The runtime registers `republishable()` among the
 * `RepublishableHistories` of its kernel.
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
