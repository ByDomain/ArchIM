<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\Capability\Capability;
use ByDomain\ArchIM\Party\Capability\CapabilityType;
use ByDomain\ArchIM\Party\Event\CapabilityAdded;
use ByDomain\ArchIM\Party\Event\CapabilityInvalidated;
use ByDomain\ArchIM\Party\PublishedLanguage\CapabilityId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use Ecotone\Messaging\Attribute\Converter;

/** Hand-written converters of the events of the `capabilities` stream for the event store. Scopes are stored as `OperatingScopeConverter` shapes them. */
final class CapabilityEventConverters
{
    #[Converter]
    public function fromCapabilityAdded(CapabilityAdded $event): array
    {
        $capability = $event->capability;
        $scopes = new OperatingScopeConverter();

        return [
            'partyId' => (string) $event->partyId,
            'capability' => [
                'id' => (string) $capability->id,
                'partyId' => (string) $capability->partyId,
                'type' => $capability->type->asString(),
                'scopes' => array_values(array_map($scopes->convertFrom(...), $capability->scopes)),
                'validity' => StoredValues::validity($capability->validity),
            ],
            'addedAt' => StoredValues::date($event->addedAt),
        ];
    }

    #[Converter]
    public function toCapabilityAdded(array $event): CapabilityAdded
    {
        $capability = $event['capability'];
        $scopes = new OperatingScopeConverter();

        return new CapabilityAdded(
            PartyId::ofString($event['partyId']),
            Capability::create(
                CapabilityId::of($capability['id']),
                PartyId::ofString($capability['partyId']),
                CapabilityType::of($capability['type']),
                array_map($scopes->convertTo(...), $capability['scopes']),
                StoredValues::toValidity($capability['validity']),
            ),
            StoredValues::toDate($event['addedAt']),
        );
    }

    #[Converter]
    public function fromCapabilityInvalidated(CapabilityInvalidated $event): array
    {
        return [
            'partyId' => (string) $event->partyId,
            'capabilityId' => (string) $event->capabilityId,
            'validTo' => StoredValues::date($event->validTo),
            'invalidatedAt' => StoredValues::date($event->invalidatedAt),
        ];
    }

    #[Converter]
    public function toCapabilityInvalidated(array $event): CapabilityInvalidated
    {
        return new CapabilityInvalidated(
            PartyId::ofString($event['partyId']),
            CapabilityId::of($event['capabilityId']),
            StoredValues::toDate($event['validTo']),
            StoredValues::toDate($event['invalidatedAt']),
        );
    }
}
