<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Http;

use ArchIM\Crm\CalendarDate;
use ArchIM\Crm\Lead\DisqualificationReason;
use ArchIM\Crm\Lead\ProposedOpportunity;
use ArchIM\Crm\Lead\Prospect;
use ArchIM\Crm\Opportunity\LossReason;
use ArchIM\Crm\Opportunity\NextStep;
use ArchIM\Crm\Opportunity\OpportunityPlan;
use ArchIM\Crm\Opportunity\OpportunityTitle;
use ArchIM\Crm\Opportunity\StageName;
use ArchIM\Crm\ReadModel\ForecastAccuracy;
use ArchIM\Crm\ReadModel\ForecastLine;
use ArchIM\Crm\ReadModel\LeadRecord;
use ArchIM\Crm\ReadModel\OpportunityRecord;
use ArchIM\Quantity\Money\Money;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;

/**
 * Opportunities and leads as CRM's API sends and answers them. An amount of money is `{amount, currencyCode}`, the
 * amount a decimal string, as CRM's public events carry it; a day is a calendar date, `2027-03-31`.
 */
final class SalesJson
{
    private const string AMOUNT = '/^-?[0-9]+(\.[0-9]+)?$/';
    private const string CURRENCY = '/^[A-Z]{3}$/';

    /** @return array<string, mixed> */
    public static function opportunity(OpportunityRecord $record): array
    {
        return [
            'opportunityId' => (string) $record->opportunityId,
            'party' => (string) $record->party,
            'title' => $record->title,
            'stage' => $record->stage,
            'probability' => $record->probability,
            'plan' => [
                'expectedValue' => ['amount' => $record->expectedAmount, 'currencyCode' => $record->expectedCurrency],
                'expectedCloseOn' => $record->expectedCloseOn,
                'nextStep' => $record->nextStepDueOn === null ? null : ['description' => $record->nextStep, 'dueOn' => $record->nextStepDueOn],
            ],
            'status' => $record->status,
            'actualValue' => $record->actualAmount === null || $record->actualCurrency === null ? null : ['amount' => $record->actualAmount, 'currencyCode' => $record->actualCurrency],
            'lossReason' => $record->lossReason,
            'interactions' => $record->interactions,
            'clientRole' => $record->clientRole,
            'clientRoleRefusal' => $record->clientRoleRefusal,
        ];
    }

    /**
     * @param list<OpportunityRecord> $records
     *
     * @return array{opportunities: list<array<string, mixed>>}
     */
    public static function pipeline(array $records): array
    {
        return ['opportunities' => array_map(self::opportunity(...), $records)];
    }

    /**
     * @param list<ForecastLine> $lines
     *
     * @return array<string, mixed>
     */
    public static function forecast(\DateTimeImmutable $from, \DateTimeImmutable $until, array $lines): array
    {
        return [
            'from' => $from->format(CalendarDate::FORMAT),
            'until' => $until->format(CalendarDate::FORMAT),
            'lines' => array_map(static fn(ForecastLine $line): array => [
                'currencyCode' => $line->currency,
                'opportunities' => $line->opportunities,
                'expected' => $line->expected,
                'weighted' => $line->weighted,
            ], $lines),
        ];
    }

    /**
     * @param list<ForecastAccuracy> $lines
     *
     * @return array<string, mixed>
     */
    public static function forecastAccuracy(\DateTimeImmutable $from, \DateTimeImmutable $until, array $lines): array
    {
        return [
            'from' => $from->format(CalendarDate::FORMAT),
            'until' => $until->format(CalendarDate::FORMAT),
            'opportunities' => array_map(static fn(ForecastAccuracy $line): array => [
                'opportunityId' => (string) $line->opportunityId,
                'currencyCode' => $line->currency,
                'firstPlan' => ['amount' => $line->firstAmount, 'closeOn' => $line->firstCloseOn],
                'lastPlan' => ['amount' => $line->lastAmount, 'closeOn' => $line->lastCloseOn],
                'revisions' => $line->revisions,
                'status' => $line->status,
                'actualAmount' => $line->actualAmount,
                'closedAt' => HttpApi::moment($line->closedAt),
            ], $lines),
        ];
    }

    /** The title an opportunity is opened with; a blank one breaks a rule of CRM (`422`), not the form of the request. */
    public static function title(JsonBody $body): OpportunityTitle
    {
        return new OpportunityTitle($body->string('title'));
    }

    public static function stage(JsonBody $body): StageName
    {
        $stage = $body->string('stage');

        return self::read(static fn(): StageName => StageName::of($stage));
    }

    /**
     * The plan of an opportunity: its expected value, the day it is expected to close, and its next step if any. A
     * negative value or a blank step breaks a rule of CRM (`422`).
     */
    public static function plan(JsonBody $body): OpportunityPlan
    {
        $plan = $body->object('plan');
        $expectedValue = self::money($plan, 'expectedValue');
        $closeOn = self::day($plan, 'expectedCloseOn');
        $nextStep = ($plan->entries()['nextStep'] ?? null) === null ? null : $plan->object('nextStep');

        return new OpportunityPlan($expectedValue, $closeOn, $nextStep === null ? null : new NextStep($nextStep->string('description'), self::day($nextStep, 'dueOn')));
    }

    /** Whether the plan sent is the opportunity's as it is: the same `PUT` again revises nothing. */
    public static function samePlan(OpportunityRecord $record, OpportunityPlan $plan): bool
    {
        return $record->expectedCurrency === $plan->expectedValue->currency()
            && $record->expectedAmount === $plan->expectedValue->value()
            && $record->expectedCloseOn === $plan->expectedCloseOn->format(CalendarDate::FORMAT)
            && $record->nextStepDueOn === $plan->nextStep?->dueOn->format(CalendarDate::FORMAT)
            && $record->nextStep === $plan->nextStep?->description;
    }

    public static function money(JsonBody $body, string $field): Money
    {
        $money = $body->object($field);
        $amount = $money->string('amount');
        $currency = $money->string('currencyCode');
        if (preg_match(self::AMOUNT, $amount) !== 1) {
            throw new MalformedRequest(\sprintf('%s.amount must be a decimal such as 1250.50, not "%s"', $field, $amount));
        }
        if (preg_match(self::CURRENCY, $currency) !== 1) {
            throw new MalformedRequest(\sprintf('%s.currencyCode must be a code of ISO 4217 such as PLN, not "%s"', $field, $currency));
        }

        return Money::of($amount, $currency);
    }

    public static function lossReason(JsonBody $body): LossReason
    {
        $reason = $body->string('reason');

        return self::read(static fn(): LossReason => LossReason::of($reason));
    }

    /** @return array<string, mixed> */
    public static function lead(LeadRecord $record): array
    {
        return [
            'leadId' => (string) $record->leadId,
            'prospect' => $record->kind === Prospect::PERSON
                ? ['kind' => $record->kind, 'firstName' => $record->firstName, 'lastName' => $record->lastName]
                : ['kind' => $record->kind, 'name' => $record->name],
            'status' => $record->status->value,
            'disqualificationReason' => $record->disqualificationReason,
            'conversionRefusal' => $record->conversionRefusal,
            'party' => $record->party === null ? null : (string) $record->party,
            'opportunity' => $record->opportunity === null ? null : (string) $record->opportunity,
            'capturedAt' => HttpApi::moment($record->capturedAt),
            'convertedAt' => HttpApi::optionalMoment($record->convertedAt),
        ];
    }

    /**
     * @param list<LeadRecord> $records
     *
     * @return array{leads: list<array<string, mixed>>}
     */
    public static function leads(array $records): array
    {
        return ['leads' => array_map(self::lead(...), $records)];
    }

    /** The prospect a lead is captured with: a person by first and last name, an organisation by name. */
    public static function prospect(JsonBody $body): Prospect
    {
        $prospect = $body->object('prospect');
        $kind = $prospect->string('kind');

        return match ($kind) {
            Prospect::PERSON => Prospect::person($prospect->string('firstName'), $prospect->string('lastName')),
            Prospect::ORGANIZATION => Prospect::organization($prospect->string('name')),
            default => throw new MalformedRequest(\sprintf('"%s" is not a kind of prospect: person or organization', $kind)),
        };
    }

    /** Whether the prospect sent is the lead's as it was captured: the same `PUT` again captures nothing. */
    public static function sameProspect(LeadRecord $record, Prospect $prospect): bool
    {
        return $record->kind === $prospect->kind
            && $record->firstName === $prospect->firstName
            && $record->lastName === $prospect->lastName
            && $record->name === $prospect->name;
    }

    /** Whether the lead's prospect has no names left: its personal data was erased, or went with its conversion. */
    public static function prospectErased(LeadRecord $record): bool
    {
        return $record->firstName === null && $record->lastName === null && $record->name === null;
    }

    public static function disqualificationReason(JsonBody $body): DisqualificationReason
    {
        $reason = $body->string('reason');

        return self::read(static fn(): DisqualificationReason => DisqualificationReason::of($reason));
    }

    /** The opportunity a lead's conversion opens. */
    public static function proposedOpportunity(JsonBody $body): ProposedOpportunity
    {
        $opportunity = $body->object('opportunity');

        return new ProposedOpportunity(self::title($opportunity), self::stage($opportunity), self::plan($opportunity));
    }

    /** A calendar date, `2027-03-31`, at midnight UTC as the module keeps it. */
    public static function day(JsonBody $body, string $field): \DateTimeImmutable
    {
        $value = $body->string($field);
        $day = \DateTimeImmutable::createFromFormat('!' . CalendarDate::FORMAT, $value, new \DateTimeZone('UTC'));
        if ($day === false || $day->format(CalendarDate::FORMAT) !== $value) {
            throw new MalformedRequest(\sprintf('%s must be a date such as 2027-03-31, not "%s"', $field, $value));
        }

        return $day;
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
