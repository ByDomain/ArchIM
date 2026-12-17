<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Crm;

use Symfony\Component\HttpFoundation\InputBag;

/**
 * What the form of a consent asks, as CRM gives one (`PUT /crm/v1/consents/{personId}/{purpose}/{channel}`): its
 * purpose and channel (CRM's vocabularies), the legal basis, the source (its kind and a detail) and, optionally, until
 * when it is valid (in the demo's time zone, sent in UTC). It is valid from now. The demo checks nothing CRM checks.
 */
final readonly class ConsentForm
{
    public const array LEGAL_BASES = ['consent', 'contract', 'legal_obligation', 'vital_interests', 'public_task', 'legitimate_interests'];

    public function __construct(
        public string $purpose = 'marketing',
        public string $channel = 'email',
        public string $legalBasis = 'consent',
        public string $sourceKind = 'web-form',
        public string $sourceDetail = '',
        public string $validUntil = '',
    ) {}

    /** @param InputBag<bool|float|int|string|null> $form */
    public static function submitted(InputBag $form): self
    {
        return new self(
            purpose: trim($form->getString('purpose')),
            channel: trim($form->getString('channel')),
            legalBasis: $form->getString('legalBasis'),
            sourceKind: trim($form->getString('sourceKind')),
            sourceDetail: trim($form->getString('sourceDetail')),
            validUntil: trim($form->getString('validUntil')),
        );
    }

    /**
     * @return array<string, mixed> the terms, valid from now, until the moment given in UTC or open
     *
     * @throws NotAMoment when they are valid until no moment of the demo's time zone
     */
    public function terms(string $timeZone): array
    {
        return [
            'legalBasis' => $this->legalBasis,
            'validUntil' => $this->validUntil === '' ? null : LocalMoment::inUtc($this->validUntil, $timeZone),
            'source' => ['kind' => $this->sourceKind, 'detail' => $this->sourceDetail],
        ];
    }

    /** The consent's path below the person's, each word encoded. */
    public function path(): string
    {
        return '/' . rawurlencode($this->purpose) . '/' . rawurlencode($this->channel);
    }
}
