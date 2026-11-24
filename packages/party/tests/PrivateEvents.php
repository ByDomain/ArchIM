<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party;

use ByDomain\ArchIM\Messaging\PublicEvent;
use Ecotone\Lite\Test\FlowTestSupport;

/** Aggregate tests assert on the events the aggregate recorded; translated public events are tested separately. */
final class PrivateEvents
{
    /** @return list<object> */
    public static function recordedBy(FlowTestSupport $ecotone): array
    {
        return array_values(array_filter(
            $ecotone->getRecordedEvents(),
            static fn(object $event): bool => !$event instanceof PublicEvent,
        ));
    }
}
