<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Infrastructure\Converter;

use ByDomain\ArchIM\Crm\CalendarDate;
use ByDomain\ArchIM\Crm\Event\InteractionLinked;
use ByDomain\ArchIM\Crm\Event\OpportunityLost;
use ByDomain\ArchIM\Crm\Event\OpportunityMoved;
use ByDomain\ArchIM\Crm\Event\OpportunityOpened;
use ByDomain\ArchIM\Crm\Event\OpportunityPlanRevised;
use ByDomain\ArchIM\Crm\Event\OpportunityWon;
use ByDomain\ArchIM\Crm\Opportunity\LossReason;
use ByDomain\ArchIM\Crm\Opportunity\NextStep;
use ByDomain\ArchIM\Crm\Opportunity\OpportunityPlan;
use ByDomain\ArchIM\Crm\Opportunity\OpportunityTitle;
use ByDomain\ArchIM\Crm\Opportunity\PipelineStage;
use ByDomain\ArchIM\Crm\Opportunity\StageName;
use ByDomain\ArchIM\Crm\PublishedLanguage\InteractionId;
use ByDomain\ArchIM\Crm\PublishedLanguage\OpportunityId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use ByDomain\ArchIM\PersonalData\PersonalDataKeys;
use ByDomain\ArchIM\PersonalData\PersonalDataSeal;
use ByDomain\ArchIM\Quantity\Money\Money;
use Ecotone\Messaging\Attribute\Converter;

/**
 * Hand-written converters of the events of the `crm_opportunity` stream. The title and the description of the next
 * step are free text about the party, sealed with its key (ADR 0011); once it is forgotten the title reads as erased
 * and a next step reads as erased, keeping its day. Stages, values and days stay plain: they are the forecast.
 */
final readonly class OpportunityEventConverters
{
    private PersonalDataSeal $seal;

    public function __construct(PersonalDataKeys $keys)
    {
        $this->seal = new PersonalDataSeal($keys);
    }

    #[Converter]
    public function fromOpened(OpportunityOpened $event): array
    {
        return [...self::of($event->opportunityId, $event->party), 'title' => $this->seal->seal($event->party, ['title' => $event->title->title]), 'stage' => self::fromStage($event->stage), 'plan' => $this->fromPlan($event->party, $event->plan), 'openedAt' => StoredValues::date($event->openedAt)];
    }

    #[Converter]
    public function toOpened(array $event): OpportunityOpened
    {
        $party = PartyId::ofString($event['party']);
        $title = $this->seal->open($party, $event['title']);

        return new OpportunityOpened(OpportunityId::ofString($event['opportunityId']), $party, $title === null ? new OpportunityTitle('', erased: true) : new OpportunityTitle($title['title']), self::toStage($event['stage']), $this->toPlan($party, $event['plan']), StoredValues::toDate($event['openedAt']));
    }

    #[Converter]
    public function fromMoved(OpportunityMoved $event): array
    {
        return [...self::of($event->opportunityId, $event->party), 'stage' => self::fromStage($event->stage), 'movedAt' => StoredValues::date($event->movedAt)];
    }

    #[Converter]
    public function toMoved(array $event): OpportunityMoved
    {
        return new OpportunityMoved(OpportunityId::ofString($event['opportunityId']), PartyId::ofString($event['party']), self::toStage($event['stage']), StoredValues::toDate($event['movedAt']));
    }

    #[Converter]
    public function fromPlanRevised(OpportunityPlanRevised $event): array
    {
        return [...self::of($event->opportunityId, $event->party), 'plan' => $this->fromPlan($event->party, $event->plan), 'revisedAt' => StoredValues::date($event->revisedAt)];
    }

    #[Converter]
    public function toPlanRevised(array $event): OpportunityPlanRevised
    {
        $party = PartyId::ofString($event['party']);

        return new OpportunityPlanRevised(OpportunityId::ofString($event['opportunityId']), $party, $this->toPlan($party, $event['plan']), StoredValues::toDate($event['revisedAt']));
    }

    #[Converter]
    public function fromInteractionLinked(InteractionLinked $event): array
    {
        return [...self::of($event->opportunityId, $event->party), 'interactionId' => (string) $event->interactionId, 'linkedAt' => StoredValues::date($event->linkedAt)];
    }

    #[Converter]
    public function toInteractionLinked(array $event): InteractionLinked
    {
        return new InteractionLinked(OpportunityId::ofString($event['opportunityId']), PartyId::ofString($event['party']), InteractionId::ofString($event['interactionId']), StoredValues::toDate($event['linkedAt']));
    }

    #[Converter]
    public function fromWon(OpportunityWon $event): array
    {
        return [...self::of($event->opportunityId, $event->party), 'actualValue' => $event->actualValue->toArray(), 'wonAt' => StoredValues::date($event->wonAt)];
    }

    #[Converter]
    public function toWon(array $event): OpportunityWon
    {
        return new OpportunityWon(OpportunityId::ofString($event['opportunityId']), PartyId::ofString($event['party']), Money::fromArray($event['actualValue']), StoredValues::toDate($event['wonAt']));
    }

    #[Converter]
    public function fromLost(OpportunityLost $event): array
    {
        return [...self::of($event->opportunityId, $event->party), 'reason' => (string) $event->reason, 'lostAt' => StoredValues::date($event->lostAt)];
    }

    #[Converter]
    public function toLost(array $event): OpportunityLost
    {
        return new OpportunityLost(OpportunityId::ofString($event['opportunityId']), PartyId::ofString($event['party']), LossReason::of($event['reason']), StoredValues::toDate($event['lostAt']));
    }

    /** @return array<string, string> */
    private static function of(OpportunityId $opportunity, PartyId $party): array
    {
        return ['opportunityId' => (string) $opportunity, 'party' => (string) $party];
    }

    /** @return array{name: string, probability: int} */
    private static function fromStage(PipelineStage $stage): array
    {
        return ['name' => (string) $stage->name, 'probability' => $stage->probability];
    }

    /** @param array{name: string, probability: int} $stage */
    private static function toStage(array $stage): PipelineStage
    {
        return new PipelineStage(StageName::of($stage['name']), $stage['probability']);
    }

    /** @return array<string, mixed> */
    private function fromPlan(PartyId $party, OpportunityPlan $plan): array
    {
        return [
            'expectedValue' => $plan->expectedValue->toArray(),
            'expectedCloseOn' => $plan->expectedCloseOn->format(CalendarDate::FORMAT),
            'nextStep' => $plan->nextStep === null ? null : ['description' => $this->seal->seal($party, ['description' => $plan->nextStep->description]), 'dueOn' => $plan->nextStep->dueOn->format(CalendarDate::FORMAT)],
        ];
    }

    /** @param array<string, mixed> $plan */
    private function toPlan(PartyId $party, array $plan): OpportunityPlan
    {
        $nextStep = null;
        if ($plan['nextStep'] !== null) {
            $description = $this->seal->open($party, $plan['nextStep']['description']);
            $nextStep = new NextStep($description['description'] ?? '', CalendarDate::of($plan['nextStep']['dueOn']), erased: $description === null);
        }

        return new OpportunityPlan(Money::fromArray($plan['expectedValue']), CalendarDate::of($plan['expectedCloseOn']), $nextStep);
    }
}
