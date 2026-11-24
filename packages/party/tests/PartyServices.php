<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party;

use ByDomain\ArchIM\Party\Infrastructure\PublicEvent\PartyPublicEventTranslator;

/** Services a Party test container needs: the module's converters and its public event translator. */
final class PartyServices
{
    /** @return list<object> */
    public static function all(): array
    {
        return [...PartyConverters::all(), new PartyPublicEventTranslator()];
    }
}
