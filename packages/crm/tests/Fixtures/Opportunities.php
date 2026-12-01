<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Fixtures;

use ByDomain\ArchIM\Crm\Opportunity\ConfiguredPipeline;
use ByDomain\ArchIM\Crm\Opportunity\NextStep;
use ByDomain\ArchIM\Crm\Opportunity\OpportunityPlan;
use ByDomain\ArchIM\Crm\Opportunity\OpportunityTitle;
use ByDomain\ArchIM\Crm\Opportunity\PipelineStage;
use ByDomain\ArchIM\Crm\Opportunity\StageName;
use ByDomain\ArchIM\Crm\PublishedLanguage\Command\OpenOpportunity;
use ByDomain\ArchIM\Crm\PublishedLanguage\OpportunityId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Quantity\Money\Money;

/** Opportunities for tests: a pipeline of three stages and an offer of pens. */
final class Opportunities
{
    public static function pipeline(): ConfiguredPipeline
    {
        return new ConfiguredPipeline([
            new PipelineStage(StageName::of('qualification'), 10),
            new PipelineStage(StageName::of('proposal'), 40),
            new PipelineStage(StageName::of('negotiation'), 70),
        ]);
    }

    public static function plan(string $amount = '12000', string $closeOn = '2027-03-31', ?string $step = 'Wysłać ofertę', string $currency = 'PLN'): OpportunityPlan
    {
        return new OpportunityPlan(
            Money::of($amount, $currency),
            new \DateTimeImmutable($closeOn . 'T00:00:00+00:00'),
            $step === null ? null : new NextStep($step, new \DateTimeImmutable('2027-01-15T00:00:00+00:00')),
        );
    }

    public static function open(PartyId $party, ?OpportunityId $id = null, string $title = 'Długopisy dla ACME', ?OpportunityPlan $plan = null, string $stage = 'qualification'): OpenOpportunity
    {
        return new OpenOpportunity($id ?? OpportunityId::random(), $party, new OpportunityTitle($title), StageName::of($stage), $plan ?? self::plan(), new \DateTimeImmutable('2026-12-01T10:00:00+00:00'));
    }
}
