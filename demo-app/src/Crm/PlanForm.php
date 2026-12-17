<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Crm;

use Symfony\Component\HttpFoundation\InputBag;

/**
 * The plan of an opportunity as a form asks it, as CRM takes it: its expected value (an amount and a currency), the day
 * it is expected to close and, optionally, a next step with the day it is due. Days are calendar dates, no moments.
 */
final readonly class PlanForm
{
    public function __construct(
        public string $amount,
        public string $currencyCode,
        public string $expectedCloseOn,
        public string $nextStep = '',
        public string $nextStepDueOn = '',
    ) {}

    /** A plan expected to close a month after today, in złoty, with no value yet. */
    public static function from(\DateTimeImmutable $today): self
    {
        return new self('', 'PLN', $today->modify('+1 month')->format('Y-m-d'));
    }

    /** @param array<string, mixed> $plan an opportunity's plan, as CRM answers it */
    public static function of(array $plan): self
    {
        $value = \is_array($plan['expectedValue'] ?? null) ? $plan['expectedValue'] : [];
        $next = \is_array($plan['nextStep'] ?? null) ? $plan['nextStep'] : [];

        return new self(
            self::text($value['amount'] ?? ''),
            self::text($value['currencyCode'] ?? ''),
            self::text($plan['expectedCloseOn'] ?? ''),
            self::text($next['description'] ?? ''),
            self::text($next['dueOn'] ?? ''),
        );
    }

    /** @param InputBag<bool|float|int|string|null> $form */
    public static function submitted(InputBag $form): self
    {
        return new self(
            trim($form->getString('amount')),
            trim($form->getString('currencyCode')),
            trim($form->getString('expectedCloseOn')),
            trim($form->getString('nextStep')),
            trim($form->getString('nextStepDueOn')),
        );
    }

    /** @return array<string, mixed> the plan; a next step only when its description or its day is given */
    public function plan(): array
    {
        return [
            'expectedValue' => ['amount' => $this->amount, 'currencyCode' => $this->currencyCode],
            'expectedCloseOn' => $this->expectedCloseOn,
            'nextStep' => $this->nextStep === '' && $this->nextStepDueOn === '' ? null : ['description' => $this->nextStep, 'dueOn' => $this->nextStepDueOn],
        ];
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }
}
