<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\ReadModel;

use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * The read side of CRM, answered by `Infrastructure\ReadModel\DbalCrmQueries` from its read models. Used by CRM's own
 * HTTP API; other modules keep their own projections of CRM's public events.
 */
#[DbalTransaction]
interface CrmQueriesGateway
{
    public const string TIMELINE = 'crm.read.timeline';

    /** @return list<TimelineEntry> latest first; retracted interactions are not on it */
    #[BusinessMethod(self::TIMELINE)]
    public function timeline(#[Payload] FindTimeline $query): array;
}
