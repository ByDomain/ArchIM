<?php

declare(strict_types=1);

namespace ArchIM\Party\ReadModel;

use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * The read side of Party, answered by `Infrastructure\ReadModel\DbalPartyQueries` from the read models the projections
 * keep in the command's transaction. Used by Party's own HTTP API; other modules keep their own projections of Party's
 * public events.
 */
#[DbalTransaction]
interface PartyQueriesGateway
{
    public const string PARTY = 'party.read.party';
    public const string SEARCH_BY_NAME = 'party.read.search-by-name';
    public const string FIND_BY_REGISTERED_IDENTIFIER = 'party.read.find-by-registered-identifier';
    public const string ADDRESSES = 'party.read.addresses';
    public const string ADDRESSES_BY_TYPE = 'party.read.addresses-by-type';
    public const string ADDRESSES_BY_USE_TYPE = 'party.read.addresses-by-use-type';
    public const string RELATIONSHIP = 'party.read.relationship';
    public const string RELATIONSHIPS = 'party.read.relationships';
    public const string RELATIONSHIPS_OF_PARTY = 'party.read.relationships-of-party';
    public const string RELATIONSHIPS_BETWEEN_PARTIES = 'party.read.relationships-between-parties';

    #[BusinessMethod(self::PARTY)]
    public function party(#[Payload] PartyId $partyId): ?PartyRecord;

    /** @return list<PartySummary> */
    #[BusinessMethod(self::SEARCH_BY_NAME)]
    public function searchByName(#[Payload] SearchPartiesByName $query): array;

    /** @return list<PartySummary> */
    #[BusinessMethod(self::FIND_BY_REGISTERED_IDENTIFIER)]
    public function findByRegisteredIdentifier(#[Payload] FindPartiesByRegisteredIdentifier $query): array;

    /** @return list<AddressRecord> */
    #[BusinessMethod(self::ADDRESSES)]
    public function addresses(#[Payload] FindAddresses $query): array;

    /** @return list<AddressRecord> */
    #[BusinessMethod(self::ADDRESSES_BY_TYPE)]
    public function addressesByType(#[Payload] FindAddressesByType $query): array;

    /** @return list<AddressRecord> */
    #[BusinessMethod(self::ADDRESSES_BY_USE_TYPE)]
    public function addressesByUseType(#[Payload] FindAddressesByUseType $query): array;

    #[BusinessMethod(self::RELATIONSHIP)]
    public function relationship(#[Payload] PartyRelationshipId $relationshipId): ?PartyRelationshipRecord;

    /** @return list<PartyRelationshipRecord> */
    #[BusinessMethod(self::RELATIONSHIPS)]
    public function relationships(#[Payload] FindRelationships $query): array;

    /** @return list<PartyRelationshipRecord> */
    #[BusinessMethod(self::RELATIONSHIPS_OF_PARTY)]
    public function relationshipsOf(#[Payload] FindPartyRelationships $query): array;

    /** @return list<PartyRelationshipRecord> */
    #[BusinessMethod(self::RELATIONSHIPS_BETWEEN_PARTIES)]
    public function relationshipsBetween(#[Payload] FindPartiesRelationships $query): array;
}
