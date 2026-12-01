<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Infrastructure\PublicEvent;

use ByDomain\ArchIM\Crm\Event;
use ByDomain\ArchIM\Crm\Interaction\InteractionContent;
use ByDomain\ArchIM\Crm\Interaction\Participant;
use ByDomain\ArchIM\Crm\PublishedLanguage\PublicEvent;
use ByDomain\ArchIM\Messaging\SourceEvent;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\EventBus;

/**
 * Translates CRM's private events into its public events (public-events.md), synchronously in the command transaction.
 * The subject and the notes of an interaction and the detail of a consent's source are personal data and never leave CRM
 * (ADR 0011).
 */
final class CrmPublicEventTranslator
{
    #[EventHandler(listenTo: Event\InteractionRecorded::NAME, endpointId: 'crm.public_event.interaction_recorded')]
    public function recorded(Event\InteractionRecorded $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\InteractionRecorded($source->aggregateId, $source->version, (string) $event->about, ...self::content($event->content)), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\InteractionAmended::NAME, endpointId: 'crm.public_event.interaction_amended')]
    public function amended(Event\InteractionAmended $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\InteractionAmended($source->aggregateId, $source->version, (string) $event->about, ...self::content($event->content)), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\InteractionRetracted::NAME, endpointId: 'crm.public_event.interaction_retracted')]
    public function retracted(Event\InteractionRetracted $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\InteractionRetracted($source->aggregateId, $source->version, (string) $event->about), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\ConsentGiven::NAME, endpointId: 'crm.public_event.consent_given')]
    public function consentGiven(Event\ConsentGiven $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $terms = $event->terms;
        $eventBus->publish(new PublicEvent\ConsentGiven($source->aggregateId, $source->version, (string) $event->person, (string) $event->purpose, (string) $event->channel, $terms->legalBasis->value, $terms->validFrom, $terms->validUntil, (string) $terms->source->kind), metadata: $source->publicMetadata());
    }

    #[EventHandler(listenTo: Event\ConsentWithdrawn::NAME, endpointId: 'crm.public_event.consent_withdrawn')]
    public function consentWithdrawn(Event\ConsentWithdrawn $event, array $metadata, #[Reference] EventBus $eventBus): void
    {
        $source = SourceEvent::fromMetadata($metadata);
        $eventBus->publish(new PublicEvent\ConsentWithdrawn($source->aggregateId, $source->version, (string) $event->person, (string) $event->purpose, (string) $event->channel, $event->withdrawnAt), metadata: $source->publicMetadata());
    }

    /** @return array{kind: string, occurredAt: \DateTimeImmutable, participants: list<array{party: string, role: string}>} */
    private static function content(InteractionContent $content): array
    {
        return [
            'kind' => (string) $content->kind,
            'occurredAt' => $content->occurredAt,
            'participants' => array_map(static fn(Participant $participant): array => ['party' => (string) $participant->party, 'role' => $participant->role->value], $content->participants),
        ];
    }
}
