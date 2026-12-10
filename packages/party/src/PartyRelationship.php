<?php

declare(strict_types=1);

namespace ArchIM\Party;

use ArchIM\Party\Event\PartyRelationshipAdded;
use ArchIM\Party\Event\PartyRelationshipInvalidated;
use ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\PartyRelationshipDefiningPolicy;
use ArchIM\Party\PartyRelationship\RelationshipName;
use ArchIM\Party\PublishedLanguage\Command\AddPartyRelationship;
use ArchIM\Party\PublishedLanguage\Command\InvalidatePartyRelationship;
use ArchIM\Party\PublishedLanguage\PartyRelationshipGateway;
use ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use ArchIM\Party\Roles\PartyRole;
use ArchIM\Validity;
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
final class PartyRelationship
{
    use WithAggregateVersioning;

    final public const string STREAM = 'party_relationship';
    final public const string AGGREGATE_TYPE = 'party_relationship';

    #[Identifier]
    private PartyRelationshipId $partyRelationshipId;
    private PartyRole $from;
    private PartyRole $to;
    private RelationshipName $name;
    private Validity $validity;

    public function __construct() {}

    #[CommandHandler(routingKey: PartyRelationshipGateway::ADD_PARTY_RELATIONSHIP)]
    public static function addPartyRelationship(
        AddPartyRelationship $command,
        #[Reference]
        PartyRelationshipDefiningPolicy $policy,
    ): array {
        if (!$policy->canDefineFor($command->from, $command->to, $command->name)) {
            throw new \DomainException(\sprintf(
                'Relationship %s is not allowed between party %s as %s and party %s as %s',
                $command->name,
                $command->from->partyId,
                $command->from->role,
                $command->to->partyId,
                $command->to->role,
            ));
        }

        return [new PartyRelationshipAdded(
            partyRelationshipId: $command->partyRelationshipId,
            name: $command->name,
            from: $command->from,
            to: $command->to,
            validity: $command->validity,
            addedAt: $command->addedAt,
        )];
    }

    #[CommandHandler(routingKey: PartyRelationshipGateway::INVALIDATE_PARTY_RELATIONSHIP)]
    public function invalidatePartyRelationship(InvalidatePartyRelationship $command): array
    {
        // validTo is the business end of the relationship, invalidatedAt only the date of the operation.
        // An invalidation can only shorten the validity; one before the relationship started ends it at its start, so
        // that it is valid at no moment after it.
        $validTo = $command->validTo < $this->validity->validFrom ? $this->validity->validFrom : $command->validTo;
        if ($validTo >= $this->validity->validTo) {
            return [];
        }

        return [new PartyRelationshipInvalidated(
            partyRelationshipId: $this->partyRelationshipId,
            name: $this->name,
            from: $this->from,
            to: $this->to,
            validTo: $validTo,
            invalidatedAt: $command->invalidatedAt,
        )];
    }

    #[EventSourcingHandler]
    public function applyPartyRelationshipAdded(PartyRelationshipAdded $event): void
    {
        $this->partyRelationshipId = $event->partyRelationshipId;
        $this->from = $event->from;
        $this->to = $event->to;
        $this->name = $event->name;
        $this->validity = $event->validity;
    }

    #[EventSourcingHandler]
    public function applyPartyRelationshipInvalidated(PartyRelationshipInvalidated $event): void
    {
        $this->validity = new Validity($this->validity->validFrom, $event->validTo);
    }

    public function validity(): Validity
    {
        return $this->validity;
    }
}
