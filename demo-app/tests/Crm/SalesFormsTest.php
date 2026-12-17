<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Crm;

use ArchIM\DemoApp\Crm\ConversionForm;
use ArchIM\DemoApp\Crm\LeadForm;
use ArchIM\DemoApp\Crm\OpportunityForm;
use ArchIM\DemoApp\Crm\PlanForm;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;

final class SalesFormsTest extends TestCase
{
    private const string UUID = '#^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$#';

    #[Test]
    public function a_plan_has_a_next_step_only_when_one_is_given(): void
    {
        $plan = PlanForm::submitted(new InputBag(['amount' => ' 12000.50 ', 'currencyCode' => ' PLN ', 'expectedCloseOn' => ' 2027-03-31 ', 'nextStep' => ' Offer ', 'nextStepDueOn' => ' 2026-12-30 ']));

        self::assertSame([
            'expectedValue' => ['amount' => '12000.50', 'currencyCode' => 'PLN'],
            'expectedCloseOn' => '2027-03-31',
            'nextStep' => ['description' => 'Offer', 'dueOn' => '2026-12-30'],
        ], $plan->plan());
        self::assertNull(PlanForm::submitted(new InputBag(['nextStep' => ' ']))->plan()['nextStep']);
        self::assertSame(['description' => '', 'dueOn' => '2026-12-30'], PlanForm::submitted(new InputBag(['nextStepDueOn' => '2026-12-30']))->plan()['nextStep'], 'a day without a description is sent, for CRM to refuse');
    }

    #[Test]
    public function a_new_plan_is_in_zloty_expected_to_close_a_month_from_today(): void
    {
        $plan = PlanForm::from(new \DateTimeImmutable('2026-12-17'));

        self::assertSame(['', 'PLN', '2027-01-17', '', ''], [$plan->amount, $plan->currencyCode, $plan->expectedCloseOn, $plan->nextStep, $plan->nextStepDueOn]);
    }

    #[Test]
    public function the_plan_of_an_opportunity_fills_the_form_revising_it(): void
    {
        $form = OpportunityForm::of([
            'opportunityId' => 'o1',
            'party' => 'p1',
            'title' => 'Pens',
            'stage' => 'proposal',
            'plan' => ['expectedValue' => ['amount' => '12000', 'currencyCode' => 'PLN'], 'expectedCloseOn' => '2027-03-31', 'nextStep' => ['description' => 'Offer', 'dueOn' => '2026-12-30']],
        ]);

        self::assertSame(['o1', 'p1', 'Pens', 'proposal'], [$form->opportunityId, $form->party, $form->title, $form->stage]);
        self::assertSame(['12000', 'PLN', '2027-03-31', 'Offer', '2026-12-30'], [$form->plan->amount, $form->plan->currencyCode, $form->plan->expectedCloseOn, $form->plan->nextStep, $form->plan->nextStepDueOn]);
        $erased = OpportunityForm::of(['title' => null, 'plan' => ['nextStep' => null]]);
        self::assertSame(['', '', ''], [$erased->title, $erased->plan->nextStep, $erased->plan->nextStepDueOn]);
        self::assertSame('', OpportunityForm::of(['plan' => ['expectedValue' => ['amount' => ['12000']]]])->plan->amount, 'what is no text fills nothing');
    }

    #[Test]
    public function an_opportunity_is_with_its_party_titled_at_its_stage_with_its_plan(): void
    {
        $form = OpportunityForm::submitted(new InputBag(['opportunityId' => 'o1', 'party' => ' p1 ', 'title' => ' Pens ', 'stage' => ' proposal ', 'amount' => '1', 'currencyCode' => 'PLN', 'expectedCloseOn' => '2027-03-31']));

        self::assertSame([
            'party' => 'p1',
            'title' => 'Pens',
            'stage' => 'proposal',
            'plan' => ['expectedValue' => ['amount' => '1', 'currencyCode' => 'PLN'], 'expectedCloseOn' => '2027-03-31', 'nextStep' => null],
        ], $form->opportunity());
    }

    #[Test]
    public function a_new_opportunity_is_at_the_first_stage_with_its_party_under_a_new_id(): void
    {
        $form = OpportunityForm::new('p1', new \DateTimeImmutable('2026-12-17'));

        self::assertMatchesRegularExpression(self::UUID, $form->opportunityId);
        self::assertSame(['p1', '', 'qualification', '2027-01-17'], [$form->party, $form->title, $form->stage, $form->plan->expectedCloseOn]);
        self::assertNotSame($form->opportunityId, OpportunityForm::new('p1', new \DateTimeImmutable())->opportunityId);
    }

    #[Test]
    public function a_lead_s_prospect_is_a_person_by_their_names_or_an_organization_by_its_name(): void
    {
        $fields = ['leadId' => 'l1', 'firstName' => ' Jan ', 'lastName' => ' Kowalski ', 'name' => ' Acme '];

        self::assertSame(['prospect' => ['kind' => 'person', 'firstName' => 'Jan', 'lastName' => 'Kowalski']], LeadForm::submitted(new InputBag([...$fields, 'kind' => 'person']))->lead());
        self::assertSame(['prospect' => ['kind' => 'organization', 'name' => 'Acme']], LeadForm::submitted(new InputBag([...$fields, 'kind' => 'organization']))->lead());
        self::assertSame('robot', LeadForm::submitted(new InputBag([...$fields, 'kind' => 'robot']))->lead()['prospect']['kind'], 'another kind is sent, for CRM to refuse');
    }

    #[Test]
    public function a_new_lead_is_a_person_under_a_new_id_which_the_form_sent_keeps(): void
    {
        $form = LeadForm::new();

        self::assertMatchesRegularExpression(self::UUID, $form->leadId);
        self::assertSame('person', $form->kind);
        self::assertSame($form->leadId, LeadForm::submitted(new InputBag(['leadId' => $form->leadId]))->leadId);
    }

    #[Test]
    public function a_lead_is_converted_into_the_party_given_or_one_party_registers(): void
    {
        $fields = ['title' => ' Deal ', 'stage' => ' proposal ', 'amount' => '5000', 'currencyCode' => 'PLN', 'expectedCloseOn' => '2027-01-17'];
        $opportunity = ['title' => 'Deal', 'stage' => 'proposal', 'plan' => ['expectedValue' => ['amount' => '5000', 'currencyCode' => 'PLN'], 'expectedCloseOn' => '2027-01-17', 'nextStep' => null]];

        self::assertSame(['opportunity' => $opportunity], ConversionForm::submitted(new InputBag([...$fields, 'party' => ' ']))->conversion());
        self::assertSame(['party' => 'p1', 'opportunity' => $opportunity], ConversionForm::submitted(new InputBag([...$fields, 'party' => ' p1 ']))->conversion());
        $new = ConversionForm::new(new \DateTimeImmutable('2026-12-17'));
        self::assertSame(['', '', 'qualification', '2027-01-17'], [$new->party, $new->title, $new->stage, $new->plan->expectedCloseOn]);
    }
}
