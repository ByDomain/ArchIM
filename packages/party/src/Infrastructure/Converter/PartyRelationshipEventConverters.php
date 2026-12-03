<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure\Converter;

use ArchIM\Party\Event\PartyRelationshipAdded;
use ArchIM\Party\Event\PartyRelationshipInvalidated;
use ArchIM\Party\PartyRelationship\RelationshipName;
use ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use Ecotone\Messaging\Attribute\Converter;

/** Hand-written converters of the events of the `party_relationship` stream for the event store. */
final class PartyRelationshipEventConverters
{
    #[Converter]
    public function fromPartyRelationshipAdded(PartyRelationshipAdded $event): array
    {
        return [
            'partyRelationshipId' => (string) $event->partyRelationshipId,
            'name' => $event->name->value,
            'from' => StoredValues::partyRole($event->from),
            'to' => StoredValues::partyRole($event->to),
            'validity' => StoredValues::validity($event->validity),
            'addedAt' => StoredValues::date($event->addedAt),
        ];
    }

    #[Converter]
    public function toPartyRelationshipAdded(array $event): PartyRelationshipAdded
    {
        return new PartyRelationshipAdded(
            PartyRelationshipId::ofString($event['partyRelationshipId']),
            RelationshipName::of($event['name']),
            StoredValues::toPartyRole($event['from']),
            StoredValues::toPartyRole($event['to']),
            StoredValues::toValidity($event['validity']),
            StoredValues::toDate($event['addedAt']),
        );
    }

    #[Converter]
    public function fromPartyRelationshipInvalidated(PartyRelationshipInvalidated $event): array
    {
        return [
            'partyRelationshipId' => (string) $event->partyRelationshipId,
            'name' => $event->name->value,
            'from' => StoredValues::partyRole($event->from),
            'to' => StoredValues::partyRole($event->to),
            'validTo' => StoredValues::date($event->validTo),
            'invalidatedAt' => StoredValues::date($event->invalidatedAt),
        ];
    }

    #[Converter]
    public function toPartyRelationshipInvalidated(array $event): PartyRelationshipInvalidated
    {
        return new PartyRelationshipInvalidated(
            PartyRelationshipId::ofString($event['partyRelationshipId']),
            RelationshipName::of($event['name']),
            StoredValues::toPartyRole($event['from']),
            StoredValues::toPartyRole($event['to']),
            StoredValues::toDate($event['validTo']),
            StoredValues::toDate($event['invalidatedAt']),
        );
    }
}
