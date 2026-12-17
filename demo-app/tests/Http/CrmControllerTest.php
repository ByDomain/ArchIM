<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Http;

use ArchIM\DemoApp\Http\CrmController;
use ArchIM\DemoApp\Modules\ModuleRefused;
use ArchIM\DemoApp\Modules\Modules;
use ArchIM\DemoApp\Tests\SignIn\Provider;
use ArchIM\DemoApp\Tests\SignIn\Session;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class CrmControllerTest extends TestCase
{
    private const string PARTY = '3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b';

    private const string INTERACTION = '7a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d';

    private const string CRM = 'http://crm-api:8080/crm/v1';

    /** @var list<array{string, string, string|null}> what the demo asked of CRM: method, address, body */
    private array $asked = [];

    /** @var list<MockResponse> */
    private array $answers = [];

    private Session $session;

    private CsrfTokenManager $csrf;

    protected function setUp(): void
    {
        $this->session = new Session(Provider::keycloak()->provider);
        $this->session->tokens()->keep(new AccessToken(['access_token' => 't', 'expires' => $this->session->in(300)]));
        $this->csrf = new CsrfTokenManager(storage: new SessionTokenStorage($this->session->requests));
    }

    protected function tearDown(): void
    {
        AccessToken::resetTimeNow();
    }

    #[Test]
    public function the_latest_interactions_of_a_party_are_shown(): void
    {
        $this->answers[] = new JsonMockResponse(['interactions' => [['occurredAt' => 'm1']]]);

        self::assertSame(self::PARTY . '|1|', $this->controller()->timeline(new Request(), self::PARTY)->getContent());
        self::assertSame([['GET', self::CRM . '/parties/' . self::PARTY . '/timeline?limit=20', null]], $this->asked);
    }

    #[Test]
    public function a_full_page_of_the_timeline_reads_further_back_from_its_last_interaction(): void
    {
        $page = array_map(static fn(int $n): array => ['occurredAt' => '2026-12-' . (30 - $n) . 'T10:00:00.000000+00:00'], range(0, 19));
        $this->answers = [new JsonMockResponse(['interactions' => $page]), new JsonMockResponse(['interactions' => []])];

        self::assertSame(self::PARTY . '|20|2026-12-11T10:00:00.000000+00:00', $this->controller()->timeline(new Request(), self::PARTY)->getContent());
        $this->controller()->timeline(new Request(['before' => '2026-12-11T10:00:00.000000+00:00']), self::PARTY);
        self::assertSame(self::CRM . '/parties/' . self::PARTY . '/timeline?limit=20&before=2026-12-11T10:00:00.000000%2B00:00', $this->asked[1][1]);
    }

    #[Test]
    public function a_new_interaction_is_about_the_party_asked_for_and_happened_now_in_the_demo_s_time_zone(): void
    {
        self::assertMatchesRegularExpression('#^[0-9a-f-]{36}\|' . self::PARTY . '\|2026-12-17T11:30\|$#', (string) $this->controller()->newInteraction(new Request(['about' => self::PARTY]))->getContent());
    }

    #[Test]
    public function an_interaction_is_recorded_under_the_id_of_its_form_in_utc_and_shown(): void
    {
        $this->answers[] = new JsonMockResponse([], ['http_code' => 201]);

        $response = $this->controller()->recordInteraction($this->form(['interactionId' => self::INTERACTION, 'about' => self::PARTY, 'kind' => 'call', 'occurredAt' => '2026-12-17T09:00', 'subject' => 'Offer'], 'record-interaction'));

        self::assertSame([['PUT', self::CRM . '/interactions/' . self::INTERACTION, '{"about":"' . self::PARTY . '","kind":"call","occurredAt":"2026-12-17T08:00:00.000000+00:00","participants":[],"subject":"Offer","notes":""}']], $this->asked);
        self::assertSame([303, '/crm/interactions/' . self::INTERACTION], [$response->getStatusCode(), $response->headers->get('Location')]);
    }

    #[Test]
    public function an_interaction_crm_refuses_shows_the_form_again_with_its_problem(): void
    {
        foreach ([400, 409, 422] as $status) {
            $this->answers[] = new JsonMockResponse(['status' => $status, 'detail' => 'Party not known'], ['http_code' => $status]);

            $response = $this->controller()->recordInteraction($this->form(['interactionId' => self::INTERACTION, 'about' => self::PARTY, 'occurredAt' => '2026-12-17T09:00'], 'record-interaction'));

            self::assertSame(422, $response->getStatusCode());
            self::assertSame(self::INTERACTION . '|' . self::PARTY . '|2026-12-17T09:00|CRM refused the interaction: Party not known', $response->getContent());
        }
    }

    #[Test]
    public function an_interaction_at_no_moment_of_the_demo_s_time_zone_is_not_sent(): void
    {
        $response = $this->controller()->recordInteraction($this->form(['interactionId' => self::INTERACTION, 'about' => self::PARTY, 'occurredAt' => '2026-03-29T02:30'], 'record-interaction'));

        self::assertSame([422, self::INTERACTION . '|' . self::PARTY . '|2026-03-29T02:30|&quot;2026-03-29T02:30&quot; is not a moment in Europe/Warsaw.'], [$response->getStatusCode(), $response->getContent()]);
        self::assertSame([], $this->asked);
    }

    #[Test]
    public function an_interaction_crm_does_not_allow_is_a_page_crm_refused(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 403], ['http_code' => 403]);

        $this->expectException(ModuleRefused::class);
        $this->controller()->recordInteraction($this->form(['interactionId' => self::INTERACTION, 'occurredAt' => '2026-12-17T09:00'], 'record-interaction'));
    }

    #[Test]
    public function an_interaction_without_the_form_s_token_or_id_is_not_sent(): void
    {
        foreach ([$this->form(['interactionId' => self::INTERACTION], 'retract-interaction'), $this->form(['interactionId' => 'i1'], 'record-interaction')] as $request) {
            try {
                $this->controller()->recordInteraction($request);
                self::fail('nothing is recorded');
            } catch (BadRequestHttpException) {
            }
        }
        self::assertSame([], $this->asked);
    }

    #[Test]
    public function an_interaction_is_shown(): void
    {
        $this->answers[] = new JsonMockResponse(['interactionId' => self::INTERACTION, 'retracted' => false]);

        self::assertSame(self::INTERACTION, $this->controller()->interaction(self::INTERACTION)->getContent());
        self::assertSame([['GET', self::CRM . '/interactions/' . self::INTERACTION, null]], $this->asked);
    }

    #[Test]
    public function an_interaction_is_retracted(): void
    {
        $this->answers[] = new MockResponse('', ['http_code' => 204]);

        $response = $this->controller()->retractInteraction($this->form([], 'retract-interaction'), self::INTERACTION);

        self::assertSame([['DELETE', self::CRM . '/interactions/' . self::INTERACTION, null]], $this->asked);
        self::assertSame([303, '/crm/interactions/' . self::INTERACTION], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame([], $this->session->session->getFlashBag()->peekAll());
    }

    #[Test]
    public function a_retraction_crm_refuses_is_told_on_the_interaction_s_page(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 409, 'title' => 'Conflict'], ['http_code' => 409]);

        self::assertSame(303, $this->controller()->retractInteraction($this->form([], 'retract-interaction'), self::INTERACTION)->getStatusCode());
        self::assertSame(['CRM refused the retraction: Conflict'], $this->session->session->getFlashBag()->get('refused'));
    }

    #[Test]
    public function a_retraction_of_an_interaction_crm_does_not_know_is_not_found(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 404], ['http_code' => 404]);

        $this->expectException(ModuleRefused::class);
        $this->controller()->retractInteraction($this->form([], 'retract-interaction'), self::INTERACTION);
    }

    #[Test]
    public function the_consents_of_a_person_are_shown_with_the_form_giving_one(): void
    {
        $this->answers[] = new JsonMockResponse(['consents' => [['purpose' => 'marketing']]]);

        $response = $this->controller()->consents(self::PARTY);

        self::assertSame([200, self::PARTY . '|1|marketing/email|6|'], [$response->getStatusCode(), $response->getContent()]);
        self::assertSame([['GET', self::CRM . '/consents/' . self::PARTY, null]], $this->asked);
    }

    #[Test]
    public function a_consent_is_given_from_now_on_the_terms_of_the_form(): void
    {
        $this->answers[] = new MockResponse('', ['http_code' => 204]);

        $response = $this->controller()->giveConsent($this->form(['purpose' => 'news letter', 'channel' => 'sms', 'legalBasis' => 'consent', 'sourceKind' => 'web-form', 'validUntil' => '2027-01-01T00:00'], 'change-consent'), self::PARTY);

        self::assertSame([['PUT', self::CRM . '/consents/' . self::PARTY . '/news%20letter/sms', '{"legalBasis":"consent","validUntil":"2026-12-31T23:00:00.000000+00:00","source":{"kind":"web-form","detail":""}}']], $this->asked);
        self::assertSame([303, '/crm/persons/' . self::PARTY . '/consents'], [$response->getStatusCode(), $response->headers->get('Location')]);
    }

    #[Test]
    public function a_consent_crm_refuses_shows_the_page_again_with_its_problem_and_the_form_as_sent(): void
    {
        $this->answers = [new JsonMockResponse(['status' => 422, 'detail' => 'Terms start too early'], ['http_code' => 422]), new JsonMockResponse(['consents' => []])];

        $response = $this->controller()->giveConsent($this->form(['purpose' => 'news', 'channel' => 'sms'], 'change-consent'), self::PARTY);

        self::assertSame([422, self::PARTY . '|0|news/sms|6|CRM refused the consent: Terms start too early'], [$response->getStatusCode(), $response->getContent()]);
    }

    #[Test]
    public function a_consent_until_no_moment_of_the_demo_s_time_zone_is_not_sent(): void
    {
        $this->answers[] = new JsonMockResponse(['consents' => []]);

        $response = $this->controller()->giveConsent($this->form(['purpose' => 'news', 'channel' => 'sms', 'validUntil' => '2027-02-30T10:00'], 'change-consent'), self::PARTY);

        self::assertSame([422, self::PARTY . '|0|news/sms|6|&quot;2027-02-30T10:00&quot; is not a moment in Europe/Warsaw.'], [$response->getStatusCode(), $response->getContent()]);
        self::assertSame(['GET'], array_column($this->asked, 0));
    }

    #[Test]
    public function a_consent_without_a_purpose_or_a_channel_is_not_sent(): void
    {
        foreach ([['purpose' => '', 'channel' => 'sms'], ['purpose' => 'news', 'channel' => ' ']] as $fields) {
            $this->answers[] = new JsonMockResponse(['consents' => []]);

            $response = $this->controller()->giveConsent($this->form($fields, 'change-consent'), self::PARTY);

            self::assertSame(422, $response->getStatusCode());
            self::assertStringEndsWith('|A consent is given for a purpose and through a channel.', (string) $response->getContent());
        }
        self::assertSame(['GET', 'GET'], array_column($this->asked, 0));
    }

    #[Test]
    public function a_consent_is_withdrawn_from_now(): void
    {
        $this->answers[] = new MockResponse('', ['http_code' => 204]);

        $response = $this->controller()->withdrawConsent($this->form([], 'change-consent'), self::PARTY, 'news?letter', 'sms#1');

        self::assertSame([['DELETE', self::CRM . '/consents/' . self::PARTY . '/news%3Fletter/sms%231', null]], $this->asked);
        self::assertSame([303, '/crm/persons/' . self::PARTY . '/consents'], [$response->getStatusCode(), $response->headers->get('Location')]);
    }

    #[Test]
    public function a_withdrawal_crm_refuses_is_told_on_the_consents_page(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 422, 'detail' => 'Never given'], ['http_code' => 422]);

        $this->controller()->withdrawConsent($this->form([], 'change-consent'), self::PARTY, 'news', 'sms');

        self::assertSame(['CRM refused the withdrawal: Never given'], $this->session->session->getFlashBag()->get('refused'));
    }

    #[Test]
    public function a_change_without_the_form_s_token_is_not_sent(): void
    {
        $changes = [
            fn(Request $request) => $this->controller()->retractInteraction($request, self::INTERACTION),
            fn(Request $request) => $this->controller()->giveConsent($request, self::PARTY),
            fn(Request $request) => $this->controller()->withdrawConsent($request, self::PARTY, 'news', 'sms'),
        ];
        foreach ($changes as $change) {
            try {
                $change($this->form(['purpose' => 'news', 'channel' => 'sms'], 'record-interaction'));
                self::fail('nothing is changed');
            } catch (BadRequestHttpException) {
            }
        }
        self::assertSame([], $this->asked);
    }

    /** @param array<string, mixed> $fields */
    private function form(array $fields, string $tokenId): Request
    {
        $request = new Request(request: [...$fields, '_csrf_token' => $this->csrf->getToken($tokenId)->getValue()]);
        $request->setSession($this->session->session);

        return $request;
    }

    private function controller(): CrmController
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->asked[] = [$method, $url, $options['body'] ?? null];

            return array_shift($this->answers) ?? throw new \LogicException('CRM was asked more than the test answers');
        });
        $routes = new RouteCollection();
        $routes->add('crm_interaction', new Route('/crm/interactions/{interactionId}'));
        $routes->add('crm_consents', new Route('/crm/persons/{personId}/consents'));
        $twig = new Environment(new ArrayLoader([
            'crm/timeline.html.twig' => '{{ partyId }}|{{ interactions|length }}|{{ earlier }}',
            'crm/new-interaction.html.twig' => '{{ form.interactionId }}|{{ form.about }}|{{ form.occurredAt }}|{{ refused }}',
            'crm/interaction.html.twig' => '{{ interaction.interactionId }}',
            'crm/consents.html.twig' => '{{ personId }}|{{ consents|length }}|{{ form.purpose }}/{{ form.channel }}|{{ legalBases|length }}|{{ refused }}',
        ]), ['strict_variables' => true]);

        return new CrmController(
            new Modules($http, $this->session->tokens(), ['crm' => 'http://crm-api:8080']),
            $twig,
            new UrlGenerator($routes, new RequestContext()),
            $this->csrf,
            new MockClock('2026-12-17 10:30:00', new \DateTimeZone('UTC')),
            'Europe/Warsaw',
        );
    }
}
