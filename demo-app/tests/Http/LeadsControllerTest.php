<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Http;

use ArchIM\DemoApp\Http\LeadsController;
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

final class LeadsControllerTest extends TestCase
{
    use ModuleAnswers;

    private const string LEAD = '7a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d';

    private const string CRM = 'http://crm-api:8080/crm/v1';

    #[Test]
    public function every_lead_is_shown_or_those_of_a_status_with_the_form_capturing_one(): void
    {
        $this->answers = [new JsonMockResponse(['leads' => [[], []]]), new JsonMockResponse(['leads' => []]), new JsonMockResponse(['leads' => []])];

        self::assertMatchesRegularExpression('#^\|2\|[0-9a-f-]{36}\|$#', (string) $this->controller()->leads(new Request())->getContent());
        self::assertStringStartsWith('qualified|0|', (string) $this->controller()->leads(new Request(['status' => 'qualified']))->getContent());
        self::assertStringStartsWith('|0|', (string) $this->controller()->leads(new Request(['status' => 'won&x=y']))->getContent(), 'a status not of the list is none');
        self::assertSame([self::CRM . '/leads', self::CRM . '/leads?status=qualified', self::CRM . '/leads'], array_column($this->asked, 1));
    }

    #[Test]
    public function a_lead_is_captured_under_the_id_of_its_form_and_shown(): void
    {
        $this->answers[] = new JsonMockResponse([], ['http_code' => 201]);

        $response = $this->controller()->capture($this->form(['leadId' => self::LEAD, 'kind' => 'person', 'firstName' => 'Jan', 'lastName' => 'Kowalski'], 'capture-lead'));

        self::assertSame([['PUT', self::CRM . '/leads/' . self::LEAD, '{"prospect":{"kind":"person","firstName":"Jan","lastName":"Kowalski"}}']], $this->asked);
        self::assertSame([303, '/crm/leads/' . self::LEAD], [$response->getStatusCode(), $response->headers->get('Location')]);
    }

    #[Test]
    public function a_lead_crm_refuses_shows_the_form_again_with_its_problem(): void
    {
        $this->answers = [new JsonMockResponse(['status' => 422, 'detail' => 'A prospect has a first name'], ['http_code' => 422]), new JsonMockResponse(['leads' => []])];

        $response = $this->controller()->capture($this->form(['leadId' => self::LEAD, 'kind' => 'person'], 'capture-lead'));

        self::assertSame([422, '|0|' . self::LEAD . '|CRM refused the lead: A prospect has a first name'], [$response->getStatusCode(), $response->getContent()]);
    }

    #[Test]
    public function a_lead_without_the_form_s_token_or_id_is_not_sent(): void
    {
        foreach ([$this->form(['leadId' => self::LEAD], 'change-lead'), $this->form(['leadId' => 'l1'], 'capture-lead')] as $request) {
            try {
                $this->controller()->capture($request);
                self::fail('nothing is captured');
            } catch (BadRequestHttpException) {
            }
        }
        self::assertSame([], $this->asked);
    }

    #[Test]
    public function a_lead_is_shown_with_a_conversion_expected_to_close_a_month_from_today(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 'qualified']);

        self::assertSame('qualified|qualification|2027-01-18|', $this->controller()->lead(self::LEAD)->getContent());
        self::assertSame([['GET', self::CRM . '/leads/' . self::LEAD, null]], $this->asked);
    }

    #[Test]
    public function a_lead_is_qualified(): void
    {
        $this->answers[] = new MockResponse('', ['http_code' => 204]);

        $response = $this->controller()->qualify($this->form([], 'change-lead'), self::LEAD);

        self::assertSame([['PUT', self::CRM . '/leads/' . self::LEAD . '/qualification', '[]']], $this->asked);
        self::assertSame([303, '/crm/leads/' . self::LEAD], [$response->getStatusCode(), $response->headers->get('Location')]);
    }

    #[Test]
    public function a_lead_is_disqualified_for_a_reason(): void
    {
        $this->answers[] = new MockResponse('', ['http_code' => 204]);

        $this->controller()->disqualify($this->form(['reason' => ' no-budget '], 'change-lead'), self::LEAD);

        self::assertSame([['PUT', self::CRM . '/leads/' . self::LEAD . '/disqualification', '{"reason":"no-budget"}']], $this->asked);
        self::assertSame([], $this->flashes());
    }

    #[Test]
    public function what_crm_refuses_of_them_is_told_on_the_lead_s_page_a_reason_not_of_its_form_too(): void
    {
        $this->answers = [
            new JsonMockResponse(['status' => 422, 'detail' => 'Converted'], ['http_code' => 422]),
            new JsonMockResponse(['status' => 400, 'detail' => 'Not a reason'], ['http_code' => 400]),
            new JsonMockResponse(['status' => 409, 'title' => 'Conflict'], ['http_code' => 409]),
        ];

        $this->controller()->qualify($this->form([], 'change-lead'), self::LEAD);
        $this->controller()->disqualify($this->form(['reason' => 'No'], 'change-lead'), self::LEAD);
        $this->controller()->disqualify($this->form(['reason' => 'x'], 'change-lead'), self::LEAD);

        self::assertSame(['refused' => ['CRM refused the qualification: Converted', 'CRM refused the disqualification: Not a reason', 'CRM refused the disqualification: Conflict']], $this->flashes());
    }

    #[Test]
    public function a_qualification_malformed_or_of_a_lead_crm_does_not_know_is_the_page_s(): void
    {
        foreach ([400, 404] as $status) {
            $this->answers[] = new JsonMockResponse(['status' => $status], ['http_code' => $status]);
            try {
                $this->controller()->qualify($this->form([], 'change-lead'), self::LEAD);
                self::fail('the page is not told');
            } catch (ModuleRefused $refusal) {
                self::assertSame($status, $refusal->status);
            }
        }
    }

    #[Test]
    public function a_lead_is_converted_into_a_party_with_the_opportunity_of_the_form(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 'converting'], ['http_code' => 202]);

        $response = $this->controller()->convert($this->form(['party' => '', 'title' => 'Deal', 'stage' => 'proposal', 'amount' => '5000', 'currencyCode' => 'PLN', 'expectedCloseOn' => '2027-01-17'], 'change-lead'), self::LEAD);

        self::assertSame([['POST', self::CRM . '/leads/' . self::LEAD . '/conversion', '{"opportunity":{"title":"Deal","stage":"proposal","plan":{"expectedValue":{"amount":"5000","currencyCode":"PLN"},"expectedCloseOn":"2027-01-17","nextStep":null}}}']], $this->asked);
        self::assertSame([303, '/crm/leads/' . self::LEAD], [$response->getStatusCode(), $response->headers->get('Location')]);
    }

    #[Test]
    public function a_conversion_crm_refuses_shows_on_the_lead_s_page_with_what_was_filled_in(): void
    {
        $this->answers = [new JsonMockResponse(['status' => 422, 'detail' => 'Stage nope is not in the pipeline'], ['http_code' => 422]), new JsonMockResponse(['status' => 'qualified'])];

        $response = $this->controller()->convert($this->form(['stage' => 'nope', 'expectedCloseOn' => '2027-02-01'], 'change-lead'), self::LEAD);

        self::assertSame([422, 'qualified|nope|2027-02-01|CRM refused the conversion: Stage nope is not in the pipeline'], [$response->getStatusCode(), $response->getContent()]);
    }

    #[Test]
    public function a_change_without_the_form_s_token_is_not_sent(): void
    {
        foreach (['qualify', 'disqualify', 'convert'] as $change) {
            try {
                $this->controller()->{$change}($this->form([], 'capture-lead'), self::LEAD);
                self::fail('nothing is changed');
            } catch (BadRequestHttpException) {
            }
        }
        self::assertSame([], $this->asked);
    }

    private function controller(): LeadsController
    {
        $routes = new RouteCollection();
        $routes->add('crm_lead', new Route('/crm/leads/{leadId}'));
        $twig = new Environment(new ArrayLoader([
            'crm/leads.html.twig' => '{{ status }}|{{ leads|length }}|{{ form.leadId }}|{{ refused }}',
            'crm/lead.html.twig' => '{{ lead.status }}|{{ form.stage }}|{{ form.plan.expectedCloseOn }}|{{ refused }}',
        ]), ['strict_variables' => true]);

        return new LeadsController(
            $this->modules(['crm' => 'http://crm-api:8080']),
            $twig,
            new UrlGenerator($routes, new RequestContext()),
            $this->csrf,
            new MockClock('2026-12-17 23:30:00', new \DateTimeZone('UTC')),
            'Europe/Warsaw',
        );
    }
}
