<?php

declare(strict_types=1);

namespace ArchIM\Party;

use ArchIM\Party\Capability\Capability;
use ArchIM\Party\Capability\CapabilityDefiningPolicy\CapabilityDefiningPolicy;
use ArchIM\Party\Capability\CapabilityType;
use ArchIM\Party\Event\CapabilityAdded;
use ArchIM\Party\Event\CapabilityInvalidated;
use ArchIM\Party\PublishedLanguage\CapabilitiesGateway;
use ArchIM\Party\PublishedLanguage\Command\AddCapability;
use ArchIM\Party\PublishedLanguage\Command\InvalidateCapability;
use ArchIM\Party\PublishedLanguage\PartyId;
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
        self::assertAllowed($policy, [], $command->capability);

        return [self::capabilityAddedEvent($command->capability, $command->addedAt)];
    }

    #[CommandHandler(routingKey: CapabilitiesGateway::ADD_CAPABILITY)]
    public function addCapability(
        #[Payload]
        AddCapability $command,
        #[Reference]
        CapabilityDefiningPolicy $policy,
    ): array {
        $capability = $command->capability;
        $existing = $this->capabilities[(string) $capability->id] ?? null;
        if ($existing !== null) {
            // a capability does not change: added again as it is, nothing; other content under its id is refused
            if ($existing->hasSameContentAs($capability)) {
                return [];
            }

            throw new \DomainException(\sprintf('Capability %s is already added with other content', $capability->id));
        }
        if (array_any($this->capabilities, static fn(Capability $held): bool => $held->hasSameContentAs($capability))) {
            throw new \DomainException(\sprintf('Capability %s has the content of another capability of party %s', $capability->id, $this->partyId));
        }
        self::assertAllowed($policy, array_values($this->capabilities), $capability);

        return [self::capabilityAddedEvent($capability, $command->addedAt)];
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
        // An invalidation can only shorten the validity; one before the capability started ends it at its start, so
        // that it is valid at no moment after it.
        $validTo = $command->validTo < $existing->validity->validFrom ? $existing->validity->validFrom : $command->validTo;
        if ($existing->validity->validTo <= $validTo) {
            return [];
        }

        return [new CapabilityInvalidated(
            partyId: $this->partyId,
            capabilityId: $command->capabilityId,
            validTo: $validTo,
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

    /** @param Capability[] $capabilities */
    private static function assertAllowed(CapabilityDefiningPolicy $policy, array $capabilities, Capability $capability): void
    {
        if (!$policy->isCapabilityAdditionAllowedFor($capabilities, $capability)) {
            throw new \DomainException(\sprintf("Capability %s is not allowed alongside the party's other capabilities", $capability->id));
        }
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
