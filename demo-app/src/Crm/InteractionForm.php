<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Crm;

use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Uid\Uuid;

/**
 * What the form of an interaction asks, as CRM's interaction takes it (`PUT /crm/v1/interactions/{interactionId}`):
 * the party it is about, its kind, when it happened (in the demo's time zone, sent in UTC), its subject and notes.
 * It has no participants. The demo checks nothing CRM checks: CRM answers what is wrong, and the form shows it.
 *
 * The interaction's id, a UUID, is chosen when the form is shown and goes with it, so a form sent twice records one
 * interaction: CRM answers the same content again as it is.
 */
final readonly class InteractionForm
{
    public function __construct(
        public string $interactionId,
        public string $about,
        public string $occurredAt,
        public string $kind = 'call',
        public string $subject = '',
        public string $notes = '',
    ) {}

    /** A form for a new interaction about a party, which happened now, under a new id. */
    public static function new(string $about, \DateTimeImmutable $now, string $timeZone): self
    {
        return new self(Uuid::v4()->toRfc4122(), $about, LocalMoment::shown($now, $timeZone));
    }

    /** @param InputBag<bool|float|int|string|null> $form */
    public static function submitted(InputBag $form): self
    {
        return new self(
            interactionId: $form->getString('interactionId'),
            about: $form->getString('about'),
            occurredAt: trim($form->getString('occurredAt')),
            kind: trim($form->getString('kind')),
            subject: trim($form->getString('subject')),
            notes: trim($form->getString('notes')),
        );
    }

    /**
     * @return array<string, mixed> the body of the interaction, when it happened in UTC
     *
     * @throws NotAMoment when it happened at no moment of the demo's time zone
     */
    public function interaction(string $timeZone): array
    {
        return [
            'about' => $this->about,
            'kind' => $this->kind,
            'occurredAt' => LocalMoment::inUtc($this->occurredAt, $timeZone),
            'participants' => [],
            'subject' => $this->subject,
            'notes' => $this->notes,
        ];
    }
}
