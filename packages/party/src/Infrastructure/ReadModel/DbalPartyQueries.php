<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure\ReadModel;

use ArchIM\Party\Address\AddressType;
use ArchIM\Party\Address\AddressUseType;
use ArchIM\Party\Organization\OrganizationNameUse;
use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use ArchIM\Party\ReadModel\AddressRecord;
use ArchIM\Party\ReadModel\FindAddresses;
use ArchIM\Party\ReadModel\FindAddressesByType;
use ArchIM\Party\ReadModel\FindAddressesByUseType;
use ArchIM\Party\ReadModel\FindPartiesByRegisteredIdentifier;
use ArchIM\Party\ReadModel\FindPartiesRelationships;
use ArchIM\Party\ReadModel\FindPartyRelationships;
use ArchIM\Party\ReadModel\FindRelationships;
use ArchIM\Party\ReadModel\PartyKind;
use ArchIM\Party\ReadModel\PartyName;
use ArchIM\Party\ReadModel\PartyQueriesGateway;
use ArchIM\Party\ReadModel\PartyRecord;
use ArchIM\Party\ReadModel\PartyRelationshipRecord;
use ArchIM\Party\ReadModel\PartySummary;
use ArchIM\Party\ReadModel\RegisteredIdentifierRecord;
use ArchIM\Party\ReadModel\SearchPartiesByName;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Ecotone\Modelling\Attribute\QueryHandler;
use Interop\Queue\ConnectionFactory;

/**
 * Answers `PartyQueriesGateway` from the tables of `PartiesProjection`, `AddressesProjection` and `RelationshipsProjection`.
 * A query without a moment asks about now, as told by Ecotone's clock.
 */
final readonly class DbalPartyQueries
{
    private const string PARTIES = PartiesProjection::PARTIES;
    private const string NAMES = PartiesProjection::NAMES;
    private const string IDENTIFIERS = PartiesProjection::IDENTIFIERS;

    public function __construct(private ConnectionFactory $connectionFactory) {}

    #[QueryHandler(PartyQueriesGateway::PARTY)]
    public function party(#[Payload] PartyId $partyId): ?PartyRecord
    {
        $party = $this->connection()->fetchAssociative('SELECT * FROM ' . self::PARTIES . ' WHERE party_id = ?', [(string) $partyId]);
        if ($party === false) {
            return null;
        }

        $names = $this->connection()->fetchAllAssociative('SELECT * FROM ' . self::NAMES . ' WHERE party_id = ? ORDER BY use', [(string) $partyId]);
        $identifiers = $this->connection()->fetchAllAssociative('SELECT * FROM ' . self::IDENTIFIERS . ' WHERE party_id = ? ORDER BY type, value', [(string) $partyId]);

        return new PartyRecord(
            $partyId,
            PartyKind::from($party['kind']),
            $party['first_name'],
            $party['last_name'],
            array_map(static fn(array $row): PartyName => new PartyName($row['name'], $row['use'], ReadModelConnection::toDate($row['valid_from']), ReadModelConnection::toDate($row['valid_to'])), $names),
            self::roles($party['roles']),
            array_map(static fn(array $row): RegisteredIdentifierRecord => new RegisteredIdentifierRecord($row['type'], $row['value'], ReadModelConnection::toDate($row['valid_from']), ReadModelConnection::toDate($row['valid_to'])), $identifiers),
            new \DateTimeImmutable($party['registered_at']),
        );
    }

    /** @return list<PartySummary> */
    #[QueryHandler(PartyQueriesGateway::SEARCH_BY_NAME)]
    public function searchByName(#[Payload] SearchPartiesByName $query, #[Reference] EcotoneClockInterface $clock): array
    {
        $kind = $query->kind === null ? '' : ' AND p.kind = :kind';

        return $this->summaries(
            'EXISTS (SELECT 1 FROM ' . self::NAMES . ' n WHERE n.party_id = p.party_id AND ' . ReadModelConnection::validAt('n') . '
                AND lower(n.name) LIKE :pattern ESCAPE \'!\')' . $kind,
            [
                'pattern' => '%' . preg_replace('/[!%_]/', '!$0', mb_strtolower(trim($query->text))) . '%',
                'validAt' => ReadModelConnection::at($query->validAt ?? $clock->now()),
                ...($query->kind === null ? [] : ['kind' => $query->kind->value]),
            ],
            $query->limit,
        );
    }

    /** @return list<PartySummary> */
    #[QueryHandler(PartyQueriesGateway::FIND_BY_REGISTERED_IDENTIFIER)]
    public function findByRegisteredIdentifier(#[Payload] FindPartiesByRegisteredIdentifier $query, #[Reference] EcotoneClockInterface $clock): array
    {
        $type = $query->type === null ? '' : ' AND i.type = :type';

        return $this->summaries(
            'EXISTS (SELECT 1 FROM ' . self::IDENTIFIERS . ' i WHERE i.party_id = p.party_id AND i.value = :value' . $type . ')',
            [
                'value' => trim($query->value),
                'validAt' => ReadModelConnection::at($clock->now()),
                ...($query->type === null ? [] : ['type' => $query->type->value]),
            ],
            500,
        );
    }

    /** @return list<AddressRecord> */
    #[QueryHandler(PartyQueriesGateway::ADDRESSES)]
    public function allAddresses(#[Payload] FindAddresses $query): array
    {
        $conditions = ['TRUE'];
        $parameters = [];
        if ($query->addressType !== null) {
            $conditions[] = 'type = :type';
            $parameters['type'] = $query->addressType->value;
        }
        if ($query->addressUseType !== null) {
            $conditions[] = 'jsonb_exists(use_types, :useType)';
            $parameters['useType'] = $query->addressUseType->value;
        }

        return $this->addresses(implode(' AND ', $conditions), $parameters, $query->partyId, $query->validAt);
    }

    /** @return list<AddressRecord> */
    #[QueryHandler(PartyQueriesGateway::ADDRESSES_BY_TYPE)]
    public function addressesByType(#[Payload] FindAddressesByType $query, #[Reference] EcotoneClockInterface $clock): array
    {
        return $this->addresses('type = :type', ['type' => $query->addressType->value], $query->partyId, $query->validAt ?? $clock->now());
    }

    /** @return list<AddressRecord> */
    #[QueryHandler(PartyQueriesGateway::ADDRESSES_BY_USE_TYPE)]
    public function addressesByUseType(#[Payload] FindAddressesByUseType $query, #[Reference] EcotoneClockInterface $clock): array
    {
        return $this->addresses('jsonb_exists(use_types, :useType)', ['useType' => $query->addressUseType->value], $query->partyId, $query->validAt ?? $clock->now());
    }

    #[QueryHandler(PartyQueriesGateway::RELATIONSHIP)]
    public function relationship(#[Payload] PartyRelationshipId $relationshipId): ?PartyRelationshipRecord
    {
        return $this->relationships('relationship_id = :relationshipId', ['relationshipId' => (string) $relationshipId], null)[0] ?? null;
    }

    /** @return list<PartyRelationshipRecord> */
    #[QueryHandler(PartyQueriesGateway::RELATIONSHIPS)]
    public function allRelationships(#[Payload] FindRelationships $query): array
    {
        if ($query->role === null) {
            return $this->relationships('(from_party_id = :partyId OR to_party_id = :partyId)', ['partyId' => (string) $query->partyId], $query->validAt);
        }

        return $this->relationships(
            '((from_party_id = :partyId AND from_role = :role) OR (to_party_id = :partyId AND to_role = :role))',
            ['partyId' => (string) $query->partyId, 'role' => (string) $query->role],
            $query->validAt,
        );
    }

    /** @return list<PartyRelationshipRecord> */
    #[QueryHandler(PartyQueriesGateway::RELATIONSHIPS_OF_PARTY)]
    public function relationshipsOf(#[Payload] FindPartyRelationships $query, #[Reference] EcotoneClockInterface $clock): array
    {
        return $this->relationships('(from_party_id = :partyId OR to_party_id = :partyId)', ['partyId' => (string) $query->partyId], $query->validAt ?? $clock->now());
    }

    /** @return list<PartyRelationshipRecord> */
    #[QueryHandler(PartyQueriesGateway::RELATIONSHIPS_BETWEEN_PARTIES)]
    public function relationshipsBetween(#[Payload] FindPartiesRelationships $query, #[Reference] EcotoneClockInterface $clock): array
    {
        return $this->relationships('from_party_id = :from AND to_party_id = :to', ['from' => (string) $query->from, 'to' => (string) $query->to], $query->validAt ?? $clock->now());
    }

    /**
     * Parties matching the condition on `p`, with the name valid at `:validAt` they are displayed under.
     *
     * @param array<string, string> $parameters
     *
     * @return list<PartySummary>
     */
    private function summaries(string $condition, array $parameters, int $limit): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT p.party_id, p.kind, p.roles,
                    (SELECT d.name FROM ' . self::NAMES . ' d
                      WHERE d.party_id = p.party_id AND d.use IN (:displayUses) AND ' . ReadModelConnection::validAt('d') . '
                      ORDER BY d.use LIMIT 1) AS name
               FROM ' . self::PARTIES . ' p
              WHERE ' . $condition . '
              ORDER BY name NULLS LAST, p.party_id
              LIMIT ' . $limit,
            [...$parameters, 'displayUses' => [PartyName::PERSON_USE, OrganizationNameUse::general->value]],
            ['displayUses' => ArrayParameterType::STRING],
        );

        return array_map(
            static fn(array $row): PartySummary => new PartySummary(PartyId::ofString($row['party_id']), PartyKind::from($row['kind']), $row['name'], self::roles($row['roles'])),
            $rows,
        );
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return list<AddressRecord>
     */
    private function addresses(string $condition, array $parameters, PartyId $partyId, ?\DateTimeImmutable $validAt): array
    {
        if ($validAt !== null) {
            $condition .= ' AND ' . ReadModelConnection::validAt();
            $parameters['validAt'] = ReadModelConnection::at($validAt);
        }
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT * FROM ' . AddressesProjection::TABLE . '
              WHERE party_id = :partyId AND ' . $condition . '
              ORDER BY type, address_id',
            [...$parameters, 'partyId' => (string) $partyId],
        );

        return array_map(
            static fn(array $row): AddressRecord => new AddressRecord(
                AddressId::ofString($row['address_id']),
                PartyId::ofString($row['party_id']),
                AddressType::from($row['type']),
                array_map(AddressUseType::from(...), json_decode($row['use_types'], true, flags: \JSON_THROW_ON_ERROR)),
                json_decode($row['details'], true, flags: \JSON_THROW_ON_ERROR),
                ReadModelConnection::toDate($row['valid_from']),
                ReadModelConnection::toDate($row['valid_to']),
            ),
            $rows,
        );
    }

    /**
     * @param array<string, string> $parameters
     *
     * @return list<PartyRelationshipRecord>
     */
    private function relationships(string $condition, array $parameters, ?\DateTimeImmutable $validAt): array
    {
        if ($validAt !== null) {
            $condition .= ' AND ' . ReadModelConnection::validAt();
            $parameters['validAt'] = ReadModelConnection::at($validAt);
        }
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT * FROM ' . RelationshipsProjection::TABLE . '
              WHERE ' . $condition . '
              ORDER BY added_at, relationship_id',
            $parameters,
        );

        return array_map(
            static fn(array $row): PartyRelationshipRecord => new PartyRelationshipRecord(
                PartyRelationshipId::ofString($row['relationship_id']),
                $row['name'],
                PartyId::ofString($row['from_party_id']),
                $row['from_role'],
                PartyId::ofString($row['to_party_id']),
                $row['to_role'],
                ReadModelConnection::toDate($row['valid_from']),
                ReadModelConnection::toDate($row['valid_to']),
                new \DateTimeImmutable($row['added_at']),
            ),
            $rows,
        );
    }

    /** @return list<string> */
    private static function roles(string $roles): array
    {
        return json_decode($roles, true, flags: \JSON_THROW_ON_ERROR);
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
