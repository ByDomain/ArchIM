<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\ReadModel;

use ByDomain\ArchIM\Party\Address\AddressType;
use ByDomain\ArchIM\Party\Addresses;
use ByDomain\ArchIM\Party\Event\AddressDefinedEvent;
use ByDomain\ArchIM\Party\Event\AddressRemovedEvent;
use ByDomain\ArchIM\Party\Event\AddressUpdatedEvent;
use ByDomain\ArchIM\Party\Event\EmailAddressDefined;
use ByDomain\ArchIM\Party\Event\EmailAddressRemoved;
use ByDomain\ArchIM\Party\Event\EmailAddressUpdated;
use ByDomain\ArchIM\Party\Event\GeoAddressDefined;
use ByDomain\ArchIM\Party\Event\GeoAddressRemoved;
use ByDomain\ArchIM\Party\Event\GeoAddressUpdated;
use ByDomain\ArchIM\Party\Event\GLNAddressDefined;
use ByDomain\ArchIM\Party\Event\GLNAddressRemoved;
use ByDomain\ArchIM\Party\Event\GLNAddressUpdated;
use ByDomain\ArchIM\Party\Infrastructure\Converter\StoredValues;
use Doctrine\DBAL\Connection;
use Ecotone\EventSourcing\Attribute\FromAggregateStream;
use Ecotone\EventSourcing\Attribute\ProjectionDelete;
use Ecotone\EventSourcing\Attribute\ProjectionInitialization;
use Ecotone\EventSourcing\Attribute\ProjectionReset;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Projecting\Attribute\ProjectionV2;
use Interop\Queue\ConnectionFactory;

/**
 * The addresses parties have now, from the `addresses` stream: a removed address is deleted, an updated one replaced;
 * validity is kept, so a query asks for the addresses valid at a moment. Synchronous: kept in the command's transaction.
 */
#[ProjectionV2(self::NAME)]
#[FromAggregateStream(Addresses::class)]
final readonly class AddressesProjection
{
    public const string NAME = 'party_addresses';
    public const string TABLE = 'party_addresses';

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
    public function whenEmailAddressDefined(EmailAddressDefined $event): void
    {
        $this->store($event, AddressType::EMAIL);
    }

    #[EventHandler]
    public function whenGeoAddressDefined(GeoAddressDefined $event): void
    {
        $this->store($event, AddressType::GEO);
    }

    #[EventHandler]
    public function whenGLNAddressDefined(GLNAddressDefined $event): void
    {
        $this->store($event, AddressType::GLN);
    }

    #[EventHandler]
    public function whenEmailAddressUpdated(EmailAddressUpdated $event): void
    {
        $this->store($event, AddressType::EMAIL);
    }

    #[EventHandler]
    public function whenGeoAddressUpdated(GeoAddressUpdated $event): void
    {
        $this->store($event, AddressType::GEO);
    }

    #[EventHandler]
    public function whenGLNAddressUpdated(GLNAddressUpdated $event): void
    {
        $this->store($event, AddressType::GLN);
    }

    #[EventHandler]
    public function whenEmailAddressRemoved(EmailAddressRemoved $event): void
    {
        $this->remove($event);
    }

    #[EventHandler]
    public function whenGeoAddressRemoved(GeoAddressRemoved $event): void
    {
        $this->remove($event);
    }

    #[EventHandler]
    public function whenGLNAddressRemoved(GLNAddressRemoved $event): void
    {
        $this->remove($event);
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
                address_id UUID PRIMARY KEY,
                party_id UUID NOT NULL,
                type TEXT NOT NULL,
                use_types JSONB NOT NULL,
                details JSONB NOT NULL,
                valid_from TIMESTAMPTZ,
                valid_to TIMESTAMPTZ
            )',
            'CREATE INDEX IF NOT EXISTS ' . self::TABLE . '_party ON ' . self::TABLE . ' (party_id, type)',
        ];
    }

    private function store(AddressDefinedEvent|AddressUpdatedEvent $event, AddressType $type): void
    {
        $address = $event->address();
        $validity = StoredValues::validity($address->validity());
        $this->connection()->executeStatement(
            'INSERT INTO ' . self::TABLE . ' (address_id, party_id, type, use_types, details, valid_from, valid_to)
             VALUES (:addressId, :partyId, :type, CAST(:useTypes AS JSONB), CAST(:details AS JSONB), :validFrom, :validTo)
             ON CONFLICT (address_id) DO UPDATE SET use_types = EXCLUDED.use_types, details = EXCLUDED.details,
                valid_from = EXCLUDED.valid_from, valid_to = EXCLUDED.valid_to',
            [
                'addressId' => (string) $event->addressId(),
                'partyId' => (string) $event->partyId(),
                'type' => $type->value,
                'useTypes' => json_encode(StoredValues::useTypes($address->useTypes()), \JSON_THROW_ON_ERROR),
                'details' => json_encode(StoredValues::addressDetails($address->addressDetails()), \JSON_THROW_ON_ERROR),
                ...$validity,
            ],
        );
    }

    private function remove(AddressRemovedEvent $event): void
    {
        $this->connection()->delete(self::TABLE, ['address_id' => (string) $event->addressId()]);
    }

    private function connection(): Connection
    {
        return ReadModelConnection::of($this->connectionFactory);
    }
}
