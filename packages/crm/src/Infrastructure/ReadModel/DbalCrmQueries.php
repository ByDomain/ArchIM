<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Infrastructure\ReadModel;

use ByDomain\ArchIM\Crm\Infrastructure\Converter\StoredValues;
use ByDomain\ArchIM\Crm\PublishedLanguage\ConsentId;
use ByDomain\ArchIM\Crm\PublishedLanguage\InteractionId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Crm\ReadModel\ConsentGrant;
use ByDomain\ArchIM\Crm\ReadModel\CrmQueriesGateway;
use ByDomain\ArchIM\Crm\ReadModel\FindTimeline;
use ByDomain\ArchIM\Crm\ReadModel\MayCommunicate;
use ByDomain\ArchIM\Crm\ReadModel\TimelineEntry;
use Doctrine\DBAL\Connection;
use Ecotone\Modelling\Attribute\QueryHandler;
use Interop\Queue\ConnectionFactory;

/** CRM's queries over its read models. */
final readonly class DbalCrmQueries
{
    private const string GRANTS = 'SELECT consent_id, purpose, channel, legal_basis, valid_from, valid_until, ends_at, ended_by, source_kind, source_detail, given_at FROM ' . ConsentsProjection::TABLE;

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

    #[QueryHandler(CrmQueriesGateway::CONSENT_IN_FORCE)]
    public function consentInForce(MayCommunicate $query): ?ConsentGrant
    {
        $row = $this->connection()->fetchAssociative(
            self::GRANTS . ' WHERE party_id = :party AND purpose = :purpose AND channel = :channel
               AND valid_from <= CAST(:at AS timestamptz)
               AND (valid_until IS NULL OR valid_until > CAST(:at AS timestamptz))
               AND (ends_at IS NULL OR ends_at > CAST(:at AS timestamptz))
             ORDER BY grant_id DESC LIMIT 1',
            ['party' => (string) $query->person, 'purpose' => (string) $query->purpose, 'channel' => (string) $query->channel, 'at' => StoredValues::date($query->at)],
        );

        return $row === false ? null : self::grant($row);
    }

    /** @return list<ConsentGrant> */
    #[QueryHandler(CrmQueriesGateway::CONSENTS)]
    public function consentsOf(PartyId $person): array
    {
        return array_map(self::grant(...), $this->connection()->fetchAllAssociative(self::GRANTS . ' WHERE party_id = :party ORDER BY purpose, channel, grant_id', ['party' => (string) $person]));
    }

    /** @param array<string, mixed> $row */
    private static function grant(array $row): ConsentGrant
    {
        return new ConsentGrant(
            ConsentId::ofString($row['consent_id']),
            $row['purpose'],
            $row['channel'],
            $row['legal_basis'],
            self::utc($row['valid_from']),
            $row['valid_until'] === null ? null : self::utc($row['valid_until']),
            $row['ends_at'] === null ? null : self::utc($row['ends_at']),
            $row['ended_by'],
            $row['source_kind'],
            $row['source_detail'],
            self::utc($row['given_at']),
        );
    }

    private static function utc(string $moment): \DateTimeImmutable
    {
        return new \DateTimeImmutable($moment)->setTimezone(new \DateTimeZone('UTC'));
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
