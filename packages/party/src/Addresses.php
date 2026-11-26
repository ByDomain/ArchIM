<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party;

use ByDomain\ArchIM\Party\Address\Address;
use ByDomain\ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy;
use ByDomain\ArchIM\Party\Address\EraseAddresses;
use ByDomain\ArchIM\Party\Event\EmailAddressDefined;
use ByDomain\ArchIM\Party\Event\EmailAddressRemoved;
use ByDomain\ArchIM\Party\Event\EmailAddressUpdated;
use ByDomain\ArchIM\Party\Event\GeoAddressDefined;
use ByDomain\ArchIM\Party\Event\GeoAddressRemoved;
use ByDomain\ArchIM\Party\Event\GeoAddressUpdated;
use ByDomain\ArchIM\Party\Event\GLNAddressDefined;
use ByDomain\ArchIM\Party\Event\GLNAddressRemoved;
use ByDomain\ArchIM\Party\Event\GLNAddressUpdated;
use ByDomain\ArchIM\Party\PublishedLanguage\AddressesGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\DefineAddress;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\RemoveAddress;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\EventSourcing\Attribute\AggregateType;
use Ecotone\EventSourcing\Attribute\Stream;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventSourcingAggregate;
use Ecotone\Modelling\Attribute\EventSourcingHandler;
use Ecotone\Modelling\Attribute\Identifier;
use Ecotone\Modelling\WithAggregateVersioning;

#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class Addresses
{
    use WithAggregateVersioning;

    public const string STREAM = 'addresses';
    protected const string AGGREGATE_TYPE = 'addresses';

    #[Identifier]
    private PartyId $partyId;

    /** @var array<string, Address> keyed by AddressId string */
    private array $addresses = [];

    public function __construct() {}

    #[CommandHandler(routingKey: AddressesGateway::DEFINE_ADDRESS)]
    public static function defineFirstAddress(
        DefineAddress $command,
        #[Reference]
        AddressDefiningPolicy $policy,
    ): array {
        if (!$policy->isAddressDefinitionAllowedFor([], $command->address)) {
            return [];
        }

        return [$command->address->toAddressDefinedEvent($command->definedAt)];
    }

    #[CommandHandler(routingKey: AddressesGateway::DEFINE_ADDRESS)]
    public function defineAddress(
        DefineAddress $command,
        #[Reference]
        AddressDefiningPolicy $policy,
    ): array {
        $incoming = $command->address;
        $existing = array_find(
            $this->addresses,
            static fn(Address $candidate): bool => $incoming->isSameIdentityAs($candidate),
        );

        if ($existing === null) {
            if (!$policy->isAddressDefinitionAllowedFor(array_values($this->addresses), $incoming)) {
                return [];
            }

            return [$incoming->toAddressDefinedEvent($command->definedAt)];
        }

        if (!$existing->differsFrom($incoming)) {
            return [];
        }

        // reuse the existing id so the update lands on the same projection row; the incoming id was only a candidate
        $updated = $incoming->withId($existing->id());
        if (!$this->isAllowedAlongsideOthers($updated, $policy)) {
            return [];
        }

        return [$updated->toAddressUpdatedEvent($command->definedAt)];
    }

    #[CommandHandler(routingKey: AddressesGateway::REMOVE_ADDRESS)]
    public static function removeAddressWhenNoAddresses(RemoveAddress $command): array
    {
        // No aggregate yet → nothing to remove; required so a replayed removal doesn't throw AggregateNotFoundException.
        return [];
    }

    #[CommandHandler(routingKey: AddressesGateway::REMOVE_ADDRESS)]
    public function removeAddress(RemoveAddress $command): array
    {
        $existing = array_find(
            $this->addresses,
            static fn(Address $candidate): bool => $candidate->addressDetails()->equals($command->details),
        );

        if ($existing === null) {
            return [];
        }

        return [$existing->toAddressRemovedEvent($command->removedAt)];
    }

    #[CommandHandler(routingKey: EraseAddresses::ROUTING_KEY)]
    public static function eraseWhenNoAddresses(EraseAddresses $command): array
    {
        // A person without addresses has nothing to erase here.
        return [];
    }

    #[CommandHandler(routingKey: EraseAddresses::ROUTING_KEY)]
    public function eraseAddresses(EraseAddresses $command): array
    {
        return array_values(array_map(static fn(Address $address): object => $address->toAddressRemovedEvent($command->erasedAt), $this->addresses));
    }

    #[EventSourcingHandler]
    public function applyEmailAddressDefined(EmailAddressDefined $event): void
    {
        $this->partyId = $event->partyId;
        $this->addresses[(string) $event->addressId] = $event->address();
    }

    #[EventSourcingHandler]
    public function applyEmailAddressUpdated(EmailAddressUpdated $event): void
    {
        $this->addresses[(string) $event->addressId] = $event->address();
    }

    #[EventSourcingHandler]
    public function applyEmailAddressRemoved(EmailAddressRemoved $event): void
    {
        unset($this->addresses[(string) $event->addressId]);
    }

    #[EventSourcingHandler]
    public function applyGeoAddressDefined(GeoAddressDefined $event): void
    {
        $this->partyId = $event->partyId;
        $this->addresses[(string) $event->addressId] = $event->address();
    }

    #[EventSourcingHandler]
    public function applyGeoAddressUpdated(GeoAddressUpdated $event): void
    {
        $this->addresses[(string) $event->addressId] = $event->address();
    }

    #[EventSourcingHandler]
    public function applyGeoAddressRemoved(GeoAddressRemoved $event): void
    {
        unset($this->addresses[(string) $event->addressId]);
    }

    #[EventSourcingHandler]
    public function applyGLNAddressDefined(GLNAddressDefined $event): void
    {
        $this->partyId = $event->partyId;
        $this->addresses[(string) $event->addressId] = $event->address();
    }

    #[EventSourcingHandler]
    public function applyGLNAddressUpdated(GLNAddressUpdated $event): void
    {
        $this->addresses[(string) $event->addressId] = $event->address();
    }

    #[EventSourcingHandler]
    public function applyGLNAddressRemoved(GLNAddressRemoved $event): void
    {
        unset($this->addresses[(string) $event->addressId]);
    }

    public function partyId(): PartyId
    {
        return $this->partyId;
    }

    /** @return Address[] */
    public function asArray(): array
    {
        return array_values($this->addresses);
    }

    public function count(): int
    {
        return \count($this->addresses);
    }

    private function isAllowedAlongsideOthers(Address $address, AddressDefiningPolicy $policy): bool
    {
        $others = array_values(
            array_filter(
                $this->addresses,
                static fn(Address $candidate): bool => !$candidate->id()->equals($address->id()),
            ),
        );

        return $policy->isAddressDefinitionAllowedFor($others, $address);
    }
}
