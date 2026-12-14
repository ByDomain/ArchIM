<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Http;

use ArchIM\Crm\Consent\ConsentChannel;
use ArchIM\Crm\Consent\ConsentPurpose;
use ArchIM\Crm\Consent\ConsentSource;
use ArchIM\Crm\Consent\ConsentTerms;
use ArchIM\Crm\Consent\LegalBasis;
use ArchIM\Crm\Consent\SourceKind;
use ArchIM\Crm\Interaction\InteractionContent;
use ArchIM\Crm\Interaction\InteractionKind;
use ArchIM\Crm\Interaction\Participant;
use ArchIM\Crm\Interaction\ParticipantRole;
use ArchIM\Crm\PublishedLanguage\PartyId;
use ArchIM\Crm\ReadModel\ConsentGrant;
use ArchIM\Crm\ReadModel\InteractionRecord;
use ArchIM\Crm\ReadModel\TimelineEntry;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Ramsey\Uuid\Uuid;

/**
 * Interactions and consents as CRM's HTTP API reads and answers them. A value whose form the API defines (a party, a
 * word of CRM's vocabularies, a role, a legal basis) and is not met cannot be read: `400`; content breaking a rule of
 * the module (a subject missing, a party twice) is refused by it: `422`. A subject, notes and the detail of a source are
 * null once the person they belong to was erased.
 */
final class CrmJson
{
    /** @return array<string, mixed> */
    public static function interaction(InteractionRecord $record): array
    {
        return [...self::entry($record->interaction), 'retracted' => $record->retracted];
    }

    /**
     * @param list<TimelineEntry> $timeline
     *
     * @return array{party: string, interactions: list<array<string, mixed>>}
     */
    public static function timeline(PartyId $party, array $timeline): array
    {
        return ['party' => (string) $party, 'interactions' => array_map(self::entry(...), $timeline)];
    }

    /** The content of an interaction as its `PUT` sends it, apart from whom it is about. */
    public static function contentOf(JsonBody $body): InteractionContent
    {
        $kind = $body->string('kind');
        $participants = array_map(static function (JsonBody $participant): Participant {
            $role = $participant->string('role');

            return new Participant(
                self::party($participant->string('party'), 'party'),
                ParticipantRole::tryFrom($role) ?? throw new MalformedRequest(\sprintf('"%s" is not a role of a participant: organizer or participant', $role)),
            );
        }, $body->objects('participants'));

        return new InteractionContent(self::read(static fn(): InteractionKind => InteractionKind::of($kind)), $body->moment('occurredAt'), $participants, $body->string('subject'), $body->optionalString('notes') ?? '');
    }

    /** Whether the content sent is the interaction's as it is: the same `PUT` again records nothing. */
    public static function sameContent(TimelineEntry $entry, InteractionContent $content): bool
    {
        $participants = array_map(static fn(Participant $participant): array => ['party' => (string) $participant->party, 'role' => $participant->role->value], $content->participants);
        $recorded = array_map(static fn(array $participant): array => ['party' => $participant['party'], 'role' => $participant['role']], $entry->participants);
        usort($recorded, static fn(array $a, array $b): int => strcmp($a['party'], $b['party']));

        return $entry->kind === (string) $content->kind
            && $entry->occurredAt == $content->occurredAt
            && $recorded === $participants
            && $entry->subject === $content->subject
            && $entry->notes === $content->notes;
    }

    /** A party named in a body: the UUID Party gave it. */
    public static function party(string $party, string $field): PartyId
    {
        if (!Uuid::isValid($party)) {
            throw new MalformedRequest(\sprintf('%s must be the UUID of a party, not "%s"', $field, $party));
        }

        return PartyId::ofString($party);
    }

    /**
     * @param list<ConsentGrant> $grants
     *
     * @return array{person: string, consents: list<array<string, mixed>>}
     */
    public static function consents(PartyId $person, array $grants): array
    {
        return ['person' => (string) $person, 'consents' => array_map(self::grant(...), $grants)];
    }

    /** @return array<string, mixed> */
    public static function inForce(PartyId $person, ConsentPurpose $purpose, ConsentChannel $channel, \DateTimeImmutable $at, ?ConsentGrant $grant): array
    {
        return [
            'person' => (string) $person,
            'purpose' => (string) $purpose,
            'channel' => (string) $channel,
            'validAt' => HttpApi::moment($at),
            'inForce' => $grant !== null,
            'consent' => $grant === null ? null : self::grant($grant),
        ];
    }

    /** The terms a `PUT` of a consent gives: valid from now unless `validFrom` says otherwise. */
    public static function termsOf(JsonBody $body, \DateTimeImmutable $now): ConsentTerms
    {
        $basis = $body->string('legalBasis');
        $source = $body->object('source');
        $kind = $source->string('kind');

        return new ConsentTerms(
            LegalBasis::tryFrom($basis) ?? throw new MalformedRequest(\sprintf('"%s" is not a legal basis: %s', $basis, implode(', ', array_map(static fn(LegalBasis $basis): string => $basis->value, LegalBasis::cases())))),
            $body->optionalMoment('validFrom') ?? $now,
            $body->optionalMoment('validUntil'),
            new ConsentSource(self::read(static fn(): SourceKind => SourceKind::of($kind)), $source->optionalString('detail') ?? ''),
        );
    }

    public static function purpose(string $purpose): ConsentPurpose
    {
        return self::read(static fn(): ConsentPurpose => ConsentPurpose::of($purpose));
    }

    public static function channel(string $channel): ConsentChannel
    {
        return self::read(static fn(): ConsentChannel => ConsentChannel::of($channel));
    }

    /** @return array<string, mixed> */
    private static function entry(TimelineEntry $entry): array
    {
        return [
            'interactionId' => (string) $entry->interactionId,
            'about' => (string) $entry->about,
            'kind' => $entry->kind,
            'occurredAt' => HttpApi::moment($entry->occurredAt),
            'participants' => array_map(static fn(array $participant): array => ['party' => $participant['party'], 'role' => $participant['role']], $entry->participants),
            'subject' => $entry->subject,
            'notes' => $entry->notes,
        ];
    }

    /** @return array<string, mixed> */
    private static function grant(ConsentGrant $grant): array
    {
        return [
            'purpose' => $grant->purpose,
            'channel' => $grant->channel,
            'legalBasis' => $grant->legalBasis,
            'validFrom' => HttpApi::moment($grant->validFrom),
            'validUntil' => HttpApi::optionalMoment($grant->validUntil),
            'endsAt' => HttpApi::optionalMoment($grant->endsAt),
            'endedBy' => $grant->endedBy,
            'source' => ['kind' => $grant->sourceKind, 'detail' => $grant->sourceDetail],
            'givenAt' => HttpApi::moment($grant->givenAt),
        ];
    }

    /**
     * A value of the module whose form is not met cannot be read.
     *
     * @template T
     *
     * @param \Closure(): T $read
     *
     * @return T
     */
    private static function read(\Closure $read): mixed
    {
        try {
            return $read();
        } catch (\InvalidArgumentException $malformed) {
            throw new MalformedRequest($malformed->getMessage(), $malformed);
        }
    }
}
