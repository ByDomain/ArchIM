<?php

declare(strict_types=1);

namespace ArchIM\Party;

use ArchIM\Party\Address\Address;
use ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy;
use ArchIM\Party\Address\EraseAddresses;
use ArchIM\Party\Event\EmailAddressDefined;
use ArchIM\Party\Event\EmailAddressRemoved;
use ArchIM\Party\Event\EmailAddressUpdated;
use ArchIM\Party\Event\GeoAddressDefined;
use ArchIM\Party\Event\GeoAddressRemoved;
use ArchIM\Party\Event\GeoAddressUpdated;
use ArchIM\Party\Event\GLNAddressDefined;
use ArchIM\Party\Event\GLNAddressRemoved;
use ArchIM\Party\Event\GLNAddressUpdated;
use ArchIM\Party\PublishedLanguage\AddressesGateway;
use ArchIM\Party\PublishedLanguage\Command\DefineAddress;
use ArchIM\Party\PublishedLanguage\Command\RemoveAddress;
use ArchIM\Party\PublishedLanguage\PartyId;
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
        self::assertAllowed($policy, [], $command->address);

        return [$command->address->toAddressDefinedEvent($command->definedAt)];
    }

    /**
     * The address of the command's id is defined, or changed to what the command carries; setting it again as it is
     * records nothing. An address keeps its kind: an e-mail address does not become a geo one under the same id.
     */
    #[CommandHandler(routingKey: AddressesGateway::DEFINE_ADDRESS)]
    public function defineAddress(
        DefineAddress $command,
        #[Reference]
        AddressDefiningPolicy $policy,
    ): array {
        $incoming = $command->address;
        $existing = $this->addresses[(string) $incoming->id()] ?? null;
        $others = array_values(array_filter($this->addresses, static fn(Address $candidate): bool => !$candidate->id()->equals($incoming->id())));

        if ($existing === null) {
            self::assertAllowed($policy, $others, $incoming);

            return [$incoming->toAddressDefinedEvent($command->definedAt)];
        }
        if ($existing::class !== $incoming::class) {
            throw new \DomainException(\sprintf('Address %s is of another kind', $incoming->id()));
        }
        if ($existing->isSameAs($incoming)) {
            return [];
        }
        self::assertAllowed($policy, $others, $incoming);

        return [$incoming->toAddressUpdatedEvent($command->definedAt)];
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
        $existing = $this->addresses[(string) $command->addressId] ?? null;

        return $existing === null ? [] : [$existing->toAddressRemovedEvent($command->removedAt)];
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

    /**
     * The policy refuses an address alongside the party's other addresses (by default: the same details twice).
     *
     * @param list<Address> $others
     */
    private static function assertAllowed(AddressDefiningPolicy $policy, array $others, Address $address): void
    {
        if (!$policy->isAddressDefinitionAllowedFor($others, $address)) {
            throw new \DomainException(\sprintf('Address %s is not allowed alongside the party\'s other addresses', $address->id()));
        }
    }
}
