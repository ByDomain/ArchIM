<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\ReadModel;

use ByDomain\ArchIM\Party\Address\AddressType;
use ByDomain\ArchIM\Party\Address\AddressUseType;
use ByDomain\ArchIM\Party\Organization\OrganizationNameUse;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use ByDomain\ArchIM\Party\ReadModel\AddressRecord;
use ByDomain\ArchIM\Party\ReadModel\FindAddressesByType;
use ByDomain\ArchIM\Party\ReadModel\FindAddressesByUseType;
use ByDomain\ArchIM\Party\ReadModel\FindPartiesByRegisteredIdentifier;
use ByDomain\ArchIM\Party\ReadModel\FindPartiesRelationships;
use ByDomain\ArchIM\Party\ReadModel\FindPartyRelationships;
use ByDomain\ArchIM\Party\ReadModel\PartyKind;
use ByDomain\ArchIM\Party\ReadModel\PartyName;
use ByDomain\ArchIM\Party\ReadModel\PartyQueriesGateway;
use ByDomain\ArchIM\Party\ReadModel\PartyRecord;
use ByDomain\ArchIM\Party\ReadModel\PartyRelationshipRecord;
use ByDomain\ArchIM\Party\ReadModel\PartySummary;
use ByDomain\ArchIM\Party\ReadModel\RegisteredIdentifierRecord;
use ByDomain\ArchIM\Party\ReadModel\SearchPartiesByName;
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
    private function addresses(string $condition, array $parameters, PartyId $partyId, \DateTimeImmutable $validAt): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT * FROM ' . AddressesProjection::TABLE . '
              WHERE party_id = :partyId AND ' . $condition . ' AND ' . ReadModelConnection::validAt() . '
              ORDER BY type, address_id',
            [...$parameters, 'partyId' => (string) $partyId, 'validAt' => ReadModelConnection::at($validAt)],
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
    private function relationships(string $condition, array $parameters, \DateTimeImmutable $validAt): array
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT * FROM ' . RelationshipsProjection::TABLE . '
              WHERE ' . $condition . ' AND ' . ReadModelConnection::validAt() . '
              ORDER BY added_at, relationship_id',
            [...$parameters, 'validAt' => ReadModelConnection::at($validAt)],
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
