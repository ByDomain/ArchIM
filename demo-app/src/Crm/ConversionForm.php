<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Crm;

use Symfony\Component\HttpFoundation\InputBag;

/**
 * What the form converting a lead asks, as CRM converts one (`POST /crm/v1/leads/{leadId}/conversion`): optionally a
 * party CRM knows to convert it into (without one, Party registers one from the prospect), and the opportunity the
 * conversion opens with it: its title, its stage and its plan.
 */
final readonly class ConversionForm
{
    public function __construct(
        public string $party,
        public string $title,
        public string $stage,
        public PlanForm $plan,
    ) {}

    public static function new(\DateTimeImmutable $today): self
    {
        return new self('', '', 'qualification', PlanForm::from($today));
    }

    /** @param InputBag<bool|float|int|string|null> $form */
    public static function submitted(InputBag $form): self
    {
        return new self(trim($form->getString('party')), trim($form->getString('title')), trim($form->getString('stage')), PlanForm::submitted($form));
    }

    /** @return array<string, mixed> the conversion; into the party given, or one Party registers */
    public function conversion(): array
    {
        return [
            ...($this->party === '' ? [] : ['party' => $this->party]),
            'opportunity' => ['title' => $this->title, 'stage' => $this->stage, 'plan' => $this->plan->plan()],
        ];
    }
}
