<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Crm;

use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Uid\Uuid;

/**
 * What the form of an opportunity asks, as CRM takes it (`PUT /crm/v1/opportunities/{opportunityId}`): the party it is
 * with, its title, its stage of the pipeline and its plan. Opened under an id chosen when the form is shown, so a form
 * sent twice opens one opportunity; sent again for an opportunity open, it moves it and revises its plan. The demo
 * checks nothing CRM checks.
 */
final readonly class OpportunityForm
{
    public function __construct(
        public string $opportunityId,
        public string $party,
        public string $title,
        public string $stage,
        public PlanForm $plan,
    ) {}

    /** A form for a new opportunity with a party, at the first stage of the demo's pipeline, under a new id. */
    public static function new(string $party, \DateTimeImmutable $today): self
    {
        return new self(Uuid::v4()->toRfc4122(), $party, '', 'qualification', PlanForm::from($today));
    }

    /** @param array<string, mixed> $opportunity as CRM answers it */
    public static function of(array $opportunity): self
    {
        return new self(
            self::text($opportunity['opportunityId'] ?? ''),
            self::text($opportunity['party'] ?? ''),
            self::text($opportunity['title'] ?? ''),
            self::text($opportunity['stage'] ?? ''),
            PlanForm::of(\is_array($opportunity['plan'] ?? null) ? $opportunity['plan'] : []),
        );
    }

    /** @param InputBag<bool|float|int|string|null> $form */
    public static function submitted(InputBag $form): self
    {
        return new self(
            $form->getString('opportunityId'),
            trim($form->getString('party')),
            trim($form->getString('title')),
            trim($form->getString('stage')),
            PlanForm::submitted($form),
        );
    }

    /** @return array<string, mixed> the body of the opportunity */
    public function opportunity(): array
    {
        return ['party' => $this->party, 'title' => $this->title, 'stage' => $this->stage, 'plan' => $this->plan->plan()];
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
