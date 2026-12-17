<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Http;

use ArchIM\DemoApp\Http\SalesController;
use ArchIM\DemoApp\Modules\ModuleRefused;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class SalesControllerTest extends TestCase
{
    use ModuleAnswers;

    private const string PARTY = '3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b';

    private const string OPPORTUNITY = '7a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d';

    private const string CRM = 'http://crm-api:8080/crm/v1';

    private const array PLAN = ['amount' => '12000', 'currencyCode' => 'PLN', 'expectedCloseOn' => '2027-03-31'];

    private const string PLAN_JSON = '"plan":{"expectedValue":{"amount":"12000","currencyCode":"PLN"},"expectedCloseOn":"2027-03-31","nextStep":null}';

    #[Test]
    public function the_open_opportunities_are_shown_of_a_party_when_asked(): void
    {
        $this->answers = [new JsonMockResponse(['opportunities' => [[], []]]), new JsonMockResponse(['opportunities' => []])];

        self::assertSame('|2', $this->controller()->opportunities(new Request())->getContent());
        self::assertSame(self::PARTY . '|0', $this->controller()->opportunities(new Request(['party' => self::PARTY]))->getContent());
        self::assertSame([self::CRM . '/opportunities', self::CRM . '/opportunities?party=' . self::PARTY], array_column($this->asked, 1));
    }

    #[Test]
    public function opportunities_of_no_party_s_id_are_not_asked_for(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->controller()->opportunities(new Request(['party' => 'p1&x=y']));
    }

    #[Test]
    public function a_new_opportunity_is_with_the_party_asked_for_expected_to_close_a_month_from_today_in_the_demo_s_time_zone(): void
    {
        self::assertMatchesRegularExpression('#^[0-9a-f-]{36}\|' . self::PARTY . '\|2027-01-18\|$#', (string) $this->controller()->new(new Request(['party' => self::PARTY]))->getContent());
    }

    #[Test]
    public function an_opportunity_is_opened_under_the_id_of_its_form_and_shown(): void
    {
        $this->answers[] = new JsonMockResponse([], ['http_code' => 201]);

        $response = $this->controller()->open($this->form(['opportunityId' => self::OPPORTUNITY, 'party' => self::PARTY, 'title' => 'Pens', 'stage' => 'proposal', ...self::PLAN], 'open-opportunity'));

        self::assertSame([['PUT', self::CRM . '/opportunities/' . self::OPPORTUNITY, '{"party":"' . self::PARTY . '","title":"Pens","stage":"proposal",' . self::PLAN_JSON . '}']], $this->asked);
        self::assertSame([303, '/crm/opportunities/' . self::OPPORTUNITY], [$response->getStatusCode(), $response->headers->get('Location')]);
    }

    #[Test]
    public function an_opportunity_crm_refuses_shows_the_form_again_with_its_problem(): void
    {
        foreach ([400, 409, 422] as $status) {
            $this->answers[] = new JsonMockResponse(['status' => $status, 'detail' => 'Stage x is not in the pipeline'], ['http_code' => $status]);

            $response = $this->controller()->open($this->form(['opportunityId' => self::OPPORTUNITY, 'party' => self::PARTY], 'open-opportunity'));

            self::assertSame([422, self::OPPORTUNITY . '|' . self::PARTY . '||CRM refused the opportunity: Stage x is not in the pipeline'], [$response->getStatusCode(), $response->getContent()]);
        }
        $this->answers[] = new JsonMockResponse(['status' => 403], ['http_code' => 403]);
        $this->expectException(ModuleRefused::class);
        $this->controller()->open($this->form(['opportunityId' => self::OPPORTUNITY], 'open-opportunity'));
    }

    #[Test]
    public function an_opportunity_without_the_form_s_token_or_id_is_not_sent(): void
    {
        foreach ([$this->form(['opportunityId' => self::OPPORTUNITY], 'change-opportunity'), $this->form(['opportunityId' => 'o1'], 'open-opportunity')] as $request) {
            try {
                $this->controller()->open($request);
                self::fail('nothing is opened');
            } catch (BadRequestHttpException) {
            }
        }
        self::assertSame([], $this->asked);
    }

    #[Test]
    public function an_opportunity_is_shown_with_the_form_revising_it_filled_in(): void
    {
        $this->answers[] = new JsonMockResponse($this->opportunity());

        self::assertSame('open|proposal|12000|', $this->controller()->opportunity(self::OPPORTUNITY)->getContent());
    }

    #[Test]
    public function an_opportunity_is_moved_and_revised_with_whom_it_is_and_its_title_as_crm_gave_them(): void
    {
        $this->answers = [new JsonMockResponse($this->opportunity()), new JsonMockResponse([])];

        $response = $this->controller()->revise($this->form(['party' => 'another', 'title' => 'Another', 'stage' => ' negotiation ', ...self::PLAN], 'change-opportunity'), self::OPPORTUNITY);

        self::assertSame(['PUT', self::CRM . '/opportunities/' . self::OPPORTUNITY, '{"party":"' . self::PARTY . '","title":"Pens","stage":"negotiation",' . self::PLAN_JSON . '}'], $this->asked[1]);
        self::assertSame([303, '/crm/opportunities/' . self::OPPORTUNITY], [$response->getStatusCode(), $response->headers->get('Location')]);
    }

    #[Test]
    public function a_revision_crm_refuses_shows_on_the_opportunity_s_page_with_what_was_filled_in(): void
    {
        $this->answers = [new JsonMockResponse($this->opportunity()), new JsonMockResponse(['status' => 422, 'detail' => 'Closed'], ['http_code' => 422])];

        $response = $this->controller()->revise($this->form(['stage' => 'nope', ...self::PLAN, 'amount' => '9'], 'change-opportunity'), self::OPPORTUNITY);

        self::assertSame([422, 'open|nope|9|CRM refused the revision: Closed'], [$response->getStatusCode(), $response->getContent()]);
    }

    #[Test]
    public function an_opportunity_is_won_for_the_value_given(): void
    {
        $this->answers[] = new MockResponse('', ['http_code' => 204]);

        $response = $this->controller()->win($this->form(['amount' => ' 11500 ', 'currencyCode' => ' PLN '], 'change-opportunity'), self::OPPORTUNITY);

        self::assertSame([['PUT', self::CRM . '/opportunities/' . self::OPPORTUNITY . '/won', '{"actualValue":{"amount":"11500","currencyCode":"PLN"}}']], $this->asked);
        self::assertSame([303, '/crm/opportunities/' . self::OPPORTUNITY], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame([], $this->flashes());
    }

    #[Test]
    public function an_opportunity_is_lost_for_a_reason(): void
    {
        $this->answers[] = new MockResponse('', ['http_code' => 204]);

        $this->controller()->lose($this->form(['reason' => ' competitor '], 'change-opportunity'), self::OPPORTUNITY);

        self::assertSame([['PUT', self::CRM . '/opportunities/' . self::OPPORTUNITY . '/lost', '{"reason":"competitor"}']], $this->asked);
    }

    #[Test]
    public function closing_it_as_crm_refuses_is_told_on_its_page_a_value_or_reason_not_of_its_form_too(): void
    {
        $this->answers = [
            new JsonMockResponse(['status' => 400, 'detail' => 'Not a decimal'], ['http_code' => 400]),
            new JsonMockResponse(['status' => 422, 'detail' => 'Closed'], ['http_code' => 422]),
            new JsonMockResponse(['status' => 409, 'title' => 'Conflict'], ['http_code' => 409]),
        ];

        $this->controller()->win($this->form(['amount' => 'abc'], 'change-opportunity'), self::OPPORTUNITY);
        $this->controller()->lose($this->form(['reason' => 'x'], 'change-opportunity'), self::OPPORTUNITY);
        $this->controller()->lose($this->form(['reason' => 'x'], 'change-opportunity'), self::OPPORTUNITY);

        self::assertSame(['refused' => ['CRM refused to win it: Not a decimal', 'CRM refused to lose it: Closed', 'CRM refused to lose it: Conflict']], $this->flashes());
    }

    #[Test]
    public function closing_one_crm_does_not_know_is_not_found(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 404], ['http_code' => 404]);

        $this->expectException(ModuleRefused::class);
        $this->controller()->win($this->form([], 'change-opportunity'), self::OPPORTUNITY);
    }

    #[Test]
    public function a_change_without_the_form_s_token_is_not_sent(): void
    {
        foreach (['revise', 'win', 'lose'] as $change) {
            try {
                $this->controller()->{$change}($this->form([], 'open-opportunity'), self::OPPORTUNITY);
                self::fail('nothing is changed');
            } catch (BadRequestHttpException) {
            }
        }
        self::assertSame([], $this->asked);
    }

    #[Test]
    public function the_forecast_is_of_three_months_from_today_unless_another_period_is_asked_for(): void
    {
        $this->answers = [new JsonMockResponse(['lines' => [[]]]), new JsonMockResponse(['lines' => []])];

        self::assertSame('2026-12-18|2027-03-18|1|', $this->controller()->forecast(new Request())->getContent());
        self::assertSame('2027-01-01|2027-01-31|0|', $this->controller()->forecast(new Request(['from' => ' 2027-01-01 ', 'until' => '2027-01-31']))->getContent());
        self::assertSame([self::CRM . '/forecast?from=2026-12-18&until=2027-03-18', self::CRM . '/forecast?from=2027-01-01&until=2027-01-31'], array_column($this->asked, 1));
    }

    #[Test]
    public function a_period_crm_refuses_shows_its_problem(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 422, 'detail' => 'Ends before it starts'], ['http_code' => 422]);

        self::assertSame('2027-02-01|2027-01-01|0|CRM refused the period: Ends before it starts', $this->controller()->forecast(new Request(['from' => '2027-02-01', 'until' => '2027-01-01']))->getContent());
    }

    /** @return array<string, mixed> */
    private function opportunity(): array
    {
        return [
            'opportunityId' => self::OPPORTUNITY,
            'party' => self::PARTY,
            'title' => 'Pens',
            'stage' => 'proposal',
            'status' => 'open',
            'plan' => ['expectedValue' => ['amount' => '12000', 'currencyCode' => 'PLN'], 'expectedCloseOn' => '2027-03-31', 'nextStep' => null],
        ];
    }

    private function controller(): SalesController
    {
        $routes = new RouteCollection();
        $routes->add('crm_opportunity', new Route('/crm/opportunities/{opportunityId}'));
        $twig = new Environment(new ArrayLoader([
            'crm/opportunities.html.twig' => '{{ party }}|{{ opportunities|length }}',
            'crm/new-opportunity.html.twig' => '{{ form.opportunityId }}|{{ form.party }}|{{ form.plan.expectedCloseOn }}|{{ refused }}',
            'crm/opportunity.html.twig' => '{{ opportunity.status }}|{{ form.stage }}|{{ form.plan.amount }}|{{ refused }}',
            'crm/forecast.html.twig' => '{{ from }}|{{ until }}|{{ lines|length }}|{{ refused }}',
        ]), ['strict_variables' => true]);

        return new SalesController(
            $this->modules(['crm' => 'http://crm-api:8080']),
            $twig,
            new UrlGenerator($routes, new RequestContext()),
            $this->csrf,
            new MockClock('2026-12-17 23:30:00', new \DateTimeZone('UTC')),
            'Europe/Warsaw',
        );
    }
}
