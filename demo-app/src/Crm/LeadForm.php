<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Crm;

use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Uid\Uuid;

/**
 * What the form of a lead asks, as CRM captures one (`PUT /crm/v1/leads/{leadId}`): its prospect, a person by their
 * first and last name or an organization by its name. Captured under an id chosen when the form is shown, so a form
 * sent twice captures one lead. The demo checks nothing CRM checks.
 */
final readonly class LeadForm
{
    public function __construct(
        public string $leadId,
        public string $kind = 'person',
        public string $firstName = '',
        public string $lastName = '',
        public string $name = '',
    ) {}

    public static function new(): self
    {
        return new self(Uuid::v4()->toRfc4122());
    }

    /** @param InputBag<bool|float|int|string|null> $form */
    public static function submitted(InputBag $form): self
    {
        return new self(
            $form->getString('leadId'),
            $form->getString('kind'),
            trim($form->getString('firstName')),
            trim($form->getString('lastName')),
            trim($form->getString('name')),
        );
    }

    /** @return array<string, mixed> the lead: a person's names, or an organization's */
    public function lead(): array
    {
        return ['prospect' => $this->kind === 'organization'
            ? ['kind' => 'organization', 'name' => $this->name]
            : ['kind' => $this->kind, 'firstName' => $this->firstName, 'lastName' => $this->lastName]];
    }
}
