<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Infrastructure\ReadModel;

use ByDomain\ArchIM\Crm\Infrastructure\Converter\StoredValues;
use ByDomain\ArchIM\Crm\PublishedLanguage\InteractionId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Crm\ReadModel\CrmQueriesGateway;
use ByDomain\ArchIM\Crm\ReadModel\FindTimeline;
use ByDomain\ArchIM\Crm\ReadModel\TimelineEntry;
use Doctrine\DBAL\Connection;
use Ecotone\Modelling\Attribute\QueryHandler;
use Interop\Queue\ConnectionFactory;

/** CRM's queries over its read models. */
final readonly class DbalCrmQueries
{
    public function __construct(private ConnectionFactory $connectionFactory) {}

    /** @return list<TimelineEntry> */
    #[QueryHandler(CrmQueriesGateway::TIMELINE)]
    public function timeline(FindTimeline $query): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT interaction_id, about, kind, occurred_at, participants, subject, notes FROM ' . TimelineProjection::TABLE . '
             WHERE NOT retracted
               AND (about = :party OR participants @> jsonb_build_array(jsonb_build_object(\'party\', CAST(:party AS text))))
               AND (CAST(:before AS timestamptz) IS NULL OR occurred_at < CAST(:before AS timestamptz))
             ORDER BY occurred_at DESC, interaction_id
             LIMIT ' . $query->limit,
            ['party' => (string) $query->party, 'before' => $query->before === null ? null : StoredValues::date($query->before)],
        );

        return array_map(static fn(array $row): TimelineEntry => new TimelineEntry(
            InteractionId::ofString($row['interaction_id']),
            PartyId::ofString($row['about']),
            $row['kind'],
            new \DateTimeImmutable($row['occurred_at'])->setTimezone(new \DateTimeZone('UTC')),
            json_decode($row['participants'], true, flags: \JSON_THROW_ON_ERROR),
            $row['subject'],
            $row['notes'],
        ), $rows);
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
