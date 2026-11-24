<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party;

use ByDomain\ArchIM\Party\Capability\Capability;
use ByDomain\ArchIM\Party\Capability\CapabilityDefiningPolicy\CapabilityDefiningPolicy;
use ByDomain\ArchIM\Party\Capability\CapabilityType;
use ByDomain\ArchIM\Party\Event\CapabilityAdded;
use ByDomain\ArchIM\Party\Event\CapabilityInvalidated;
use ByDomain\ArchIM\Party\PublishedLanguage\CapabilitiesGateway;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\AddCapability;
use ByDomain\ArchIM\Party\PublishedLanguage\Command\InvalidateCapability;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\EventSourcing\Attribute\AggregateType;
use Ecotone\EventSourcing\Attribute\Stream;
use Ecotone\Messaging\Attribute\Parameter\Header;
use Ecotone\Messaging\Attribute\Parameter\Payload;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\CommandHandler;
use Ecotone\Modelling\Attribute\EventSourcingAggregate;
use Ecotone\Modelling\Attribute\EventSourcingHandler;
use Ecotone\Modelling\Attribute\Identifier;
use Ecotone\Modelling\Attribute\QueryHandler;
use Ecotone\Modelling\WithAggregateVersioning;

#[EventSourcingAggregate]
#[Stream(self::STREAM)]
#[AggregateType(self::AGGREGATE_TYPE)]
final class Capabilities
{
    use WithAggregateVersioning;

    final public const string STREAM = 'capabilities';
    final public const string AGGREGATE_TYPE = 'capabilities';

    #[Identifier]
    private PartyId $partyId;

    /** @var array<string, Capability> keyed by CapabilityId string */
    private array $capabilities = [];

    public function __construct() {}

    #[CommandHandler(routingKey: CapabilitiesGateway::ADD_CAPABILITY)]
    public static function addFirstCapability(
        #[Payload]
        AddCapability $command,
        #[Reference]
        CapabilityDefiningPolicy $policy,
    ): array {
        if (!$policy->isCapabilityAdditionAllowedFor([], $command->capability)) {
            return [];
        }

        return [self::capabilityAddedEvent($command->capability, $command->addedAt)];
    }

    #[CommandHandler(routingKey: CapabilitiesGateway::ADD_CAPABILITY)]
    public function addCapability(
        #[Payload]
        AddCapability $command,
        #[Reference]
        CapabilityDefiningPolicy $policy,
    ): array {
        $existingCapability = array_find($this->capabilities, static fn(Capability $capability): bool => $capability->hasSameContentAs($command->capability));
        if ($existingCapability !== null) {
            return [];
        }

        if (!$policy->isCapabilityAdditionAllowedFor(array_values($this->capabilities), $command->capability)) {
            return [];
        }

        return [self::capabilityAddedEvent($command->capability, $command->addedAt)];
    }

    #[CommandHandler(routingKey: CapabilitiesGateway::INVALIDATE_CAPABILITY)]
    public function invalidateCapability(InvalidateCapability $command): array
    {
        $id = (string) $command->capabilityId;
        $existing = $this->capabilities[$id] ?? null;
        if ($existing === null) {
            return [];
        }
        // validTo is the business end of the capability, invalidatedAt only the date of the operation.
        // An invalidation can only shorten the validity, and never before it started.
        if ($command->validTo < $existing->validity->validFrom || $existing->validity->validTo <= $command->validTo) {
            return [];
        }

        return [new CapabilityInvalidated(
            partyId: $this->partyId,
            capabilityId: $command->capabilityId,
            validTo: $command->validTo,
            invalidatedAt: $command->invalidatedAt,
        )];
    }

    /**
     * @return Capability[]
     */
    #[QueryHandler(routingKey: CapabilitiesGateway::FIND_CAPABILITIES)]
    public function capabilitiesOf(
        #[Header(CapabilitiesGateway::FIND_CAPABILITIES_FILTER_BY_TYPE)]
        ?CapabilityType $type = null,
    ): array {
        $capabilities = array_values(
            array_filter(
                $this->capabilities,
                static fn(Capability $candidate): bool => $type === null || $candidate->type->equals($type),
            ),
        );

        usort($capabilities, static fn(Capability $left, Capability $right) => $left->validity->validFrom <=> $right->validity->validFrom);

        return $capabilities;
    }

    /**
     * @return Capability[]
     */
    #[QueryHandler(routingKey: CapabilitiesGateway::FIND_CAPABILITIES_VALID_AT)]
    public function capabilitiesValidAt(
        #[Payload]
        \DateTimeImmutable $validAt,
        #[Header(CapabilitiesGateway::FIND_CAPABILITIES_FILTER_BY_TYPE)]
        ?CapabilityType $type = null,
    ): array {
        return array_values(array_filter($this->capabilitiesOf($type), static fn(Capability $candidate): bool => $candidate->isValidAt($validAt)));
    }

    #[EventSourcingHandler]
    public function applyCapabilityAdded(CapabilityAdded $event): void
    {
        $this->partyId = $event->partyId;
        $this->capabilities[(string) $event->capability->id] = $event->capability;
    }

    #[EventSourcingHandler]
    public function applyCapabilityInvalidated(CapabilityInvalidated $event): void
    {
        $id = (string) $event->capabilityId;
        if (!isset($this->capabilities[$id])) {
            return;
        }
        $this->capabilities[$id] = $this->capabilities[$id]->invalidateAt($event->validTo);
    }

    private static function capabilityAddedEvent(Capability $capability, \DateTimeImmutable $addedAt): CapabilityAdded
    {
        return new CapabilityAdded(
            partyId: $capability->partyId,
            capability: $capability,
            addedAt: $addedAt,
        );
    }
}
