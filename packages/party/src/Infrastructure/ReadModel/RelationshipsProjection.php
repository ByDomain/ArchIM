<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\ReadModel;

use ByDomain\ArchIM\Party\Event\PartyRelationshipAdded;
use ByDomain\ArchIM\Party\Event\PartyRelationshipInvalidated;
use ByDomain\ArchIM\Party\Infrastructure\Converter\StoredValues;
use ByDomain\ArchIM\Party\PartyRelationship;
use Doctrine\DBAL\Connection;
use Ecotone\EventSourcing\Attribute\FromAggregateStream;
use Ecotone\EventSourcing\Attribute\ProjectionDelete;
use Ecotone\EventSourcing\Attribute\ProjectionInitialization;
use Ecotone\EventSourcing\Attribute\ProjectionReset;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Projecting\Attribute\ProjectionV2;
use Interop\Queue\ConnectionFactory;

/**
 * Relationships between parties with their validity, from the `party_relationship` stream; an invalidated relationship
 * keeps its row with the shortened validity. Synchronous: kept in the command's transaction.
 */
#[ProjectionV2(self::NAME)]
#[FromAggregateStream(PartyRelationship::class)]
final readonly class RelationshipsProjection
{
    public const string NAME = 'party_relationships';
    public const string TABLE = 'party_relationships';

    public function __construct(private ConnectionFactory $connectionFactory) {}

    #[ProjectionInitialization]
    public function initialize(): void
    {
        foreach (self::schemaSql() as $statement) {
            $this->connection()->executeStatement($statement);
        }
    }

    #[ProjectionReset]
    public function reset(): void
    {
        $this->connection()->executeStatement('DELETE FROM ' . self::TABLE);
    }

    #[ProjectionDelete]
    public function delete(): void
    {
        $this->connection()->executeStatement('DROP TABLE IF EXISTS ' . self::TABLE);
    }

    #[EventHandler]
    public function whenPartyRelationshipAdded(PartyRelationshipAdded $event): void
    {
        $validity = StoredValues::validity($event->validity);
        $this->connection()->insert(self::TABLE, [
            'relationship_id' => (string) $event->partyRelationshipId,
            'name' => $event->name->value,
            'from_party_id' => (string) $event->from->partyId,
            'from_role' => (string) $event->from->role,
            'to_party_id' => (string) $event->to->partyId,
            'to_role' => (string) $event->to->role,
            'valid_from' => $validity['validFrom'],
            'valid_to' => $validity['validTo'],
            'added_at' => StoredValues::date($event->addedAt),
        ]);
    }

    #[EventHandler]
    public function whenPartyRelationshipInvalidated(PartyRelationshipInvalidated $event): void
    {
        $this->connection()->update(self::TABLE, ['valid_to' => StoredValues::date($event->validTo)], ['relationship_id' => (string) $event->partyRelationshipId]);
    }

    /**
     * The table and its indexes; idempotent.
     *
     * @return list<string>
     */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                relationship_id UUID PRIMARY KEY,
                name TEXT NOT NULL,
                from_party_id UUID NOT NULL,
                from_role TEXT NOT NULL,
                to_party_id UUID NOT NULL,
                to_role TEXT NOT NULL,
                valid_from TIMESTAMPTZ,
                valid_to TIMESTAMPTZ,
                added_at TIMESTAMPTZ NOT NULL
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_from ON ' . self::TABLE . ' (from_party_id, to_party_id)',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_to ON ' . self::TABLE . ' (to_party_id)',
        ];
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
