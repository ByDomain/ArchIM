<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Http;

use ArchIM\DemoApp\Http\CatalogController;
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

final class CatalogControllerTest extends TestCase
{
    private const string ENTRY = '7a1b2c3d-4e5f-4a6b-8c7d-9e0f1a2b3c4d';

    /** @var list<array{string, string, string|null}> what the demo asked of Catalog: method, address, body */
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
    public function the_offer_of_web_in_polish_is_shown_unless_another_is_asked_for(): void
    {
        $this->answers = [new JsonMockResponse(['offer' => [['entryId' => 'e1']]]), new JsonMockResponse(['offer' => []])];

        self::assertSame('web|pl-PL|1|', $this->controller()->offer(new Request(['channel' => ' '], []))->getContent());
        self::assertSame('shop|en|0|', $this->controller()->offer(new Request(['channel' => ' shop ', 'locale' => 'en']))->getContent());
        self::assertSame([
            'http://catalog-api:8080/catalog/v1/offer?channel=web&locale=pl-PL',
            'http://catalog-api:8080/catalog/v1/offer?channel=shop&locale=en',
        ], array_column($this->asked, 1));
    }

    #[Test]
    public function an_offer_catalog_refuses_shows_its_problem(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 400, 'detail' => 'Not a channel'], ['http_code' => 400]);

        self::assertSame('Web!|pl-PL|0|400', $this->controller()->offer(new Request(['channel' => 'Web!']))->getContent());
    }

    #[Test]
    public function an_offer_catalog_does_not_allow_is_a_page_catalog_refused(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 403], ['http_code' => 403]);

        $this->expectException(ModuleRefused::class);
        $this->controller()->offer(new Request());
    }

    #[Test]
    public function the_entries_of_a_product_are_read_at_its_id_encoded(): void
    {
        $this->answers[] = new JsonMockResponse(['entries' => [['entryId' => 'e1'], ['entryId' => 'e2']]]);

        self::assertSame('pen?p-100|2', $this->controller()->product('pen?p-100')->getContent());
        self::assertSame('http://catalog-api:8080/catalog/v1/products/pen%3Fp-100/entries', $this->asked[0][1]);
    }

    #[Test]
    public function a_new_entry_is_of_the_product_it_was_asked_for(): void
    {
        self::assertMatchesRegularExpression('#^[0-9a-f-]{36}\|pen-p100\|$#', (string) $this->controller()->new(new Request(['product' => 'pen-p100']))->getContent());
    }

    #[Test]
    public function an_entry_is_drafted_under_the_id_of_its_form_and_shown(): void
    {
        $this->answers[] = new JsonMockResponse([], ['http_code' => 201]);

        $response = $this->controller()->draft($this->form(['entryId' => self::ENTRY, 'product' => 'pen-p100', 'locale' => 'pl-PL', 'name' => 'Pen', 'channels' => 'web'], 'draft-catalog-entry'));

        self::assertSame([['PUT', 'http://catalog-api:8080/catalog/v1/entries/' . self::ENTRY, '{"product":"pen-p100","texts":[{"locale":"pl-PL","name":"Pen","description":""}],"channels":["web"],"metadata":[]}']], $this->asked);
        self::assertSame([303, '/catalog/entries/' . self::ENTRY], [$response->getStatusCode(), $response->headers->get('Location')]);
    }

    #[Test]
    public function an_entry_catalog_refuses_shows_the_form_again_with_its_problem(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 422, 'detail' => 'Definition pen is not published'], ['http_code' => 422]);

        $response = $this->controller()->draft($this->form(['entryId' => self::ENTRY, 'product' => 'pen'], 'draft-catalog-entry'));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(self::ENTRY . '|pen|catalog answered 422: Definition pen is not published', $response->getContent());
    }

    #[Test]
    public function an_entry_without_the_form_s_token_or_id_is_not_sent(): void
    {
        foreach ([$this->form(['entryId' => self::ENTRY], 'change-catalog-entry'), $this->form(['entryId' => 'e1'], 'draft-catalog-entry')] as $request) {
            try {
                $this->controller()->draft($request);
                self::fail('nothing is drafted');
            } catch (BadRequestHttpException) {
            }
        }
        self::assertSame([], $this->asked);
    }

    #[Test]
    public function an_entry_is_shown(): void
    {
        $this->answers[] = new JsonMockResponse(['entryId' => self::ENTRY, 'status' => 'draft']);

        self::assertSame('draft', $this->controller()->entry(self::ENTRY)->getContent());
        self::assertSame([['GET', 'http://catalog-api:8080/catalog/v1/entries/' . self::ENTRY, null]], $this->asked);
    }

    #[Test]
    public function an_entry_is_published(): void
    {
        $this->answers[] = new MockResponse('', ['http_code' => 204]);

        $response = $this->controller()->publish($this->form([], 'change-catalog-entry'), self::ENTRY);

        self::assertSame([['PUT', 'http://catalog-api:8080/catalog/v1/entries/' . self::ENTRY . '/publication', '[]']], $this->asked);
        self::assertSame([303, '/catalog/entries/' . self::ENTRY], [$response->getStatusCode(), $response->headers->get('Location')]);
        self::assertSame([], $this->session->session->getFlashBag()->peekAll());
    }

    #[Test]
    public function an_entry_is_withdrawn_from_now(): void
    {
        $this->answers[] = new MockResponse('', ['http_code' => 204]);

        $this->controller()->withdraw($this->form([], 'change-catalog-entry'), self::ENTRY);

        self::assertSame([['PUT', 'http://catalog-api:8080/catalog/v1/entries/' . self::ENTRY . '/withdrawal', '{"withdrawnFrom":"2026-12-17T09:30:00.000000+00:00"}']], $this->asked);
    }

    #[Test]
    public function a_publication_catalog_refuses_is_told_on_the_entry_s_page(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 422, 'detail' => 'A draft is published with a channel and a text.'], ['http_code' => 422]);

        $response = $this->controller()->publish($this->form([], 'change-catalog-entry'), self::ENTRY);

        self::assertSame(303, $response->getStatusCode());
        self::assertSame(['Catalog refused the publication: A draft is published with a channel and a text.'], $this->session->session->getFlashBag()->get('refused'));
    }

    #[Test]
    public function a_withdrawal_catalog_refuses_is_told_on_the_entry_s_page(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 409, 'title' => 'Conflict'], ['http_code' => 409]);

        $this->controller()->withdraw($this->form([], 'change-catalog-entry'), self::ENTRY);

        self::assertSame(['Catalog refused the withdrawal: Conflict'], $this->session->session->getFlashBag()->get('refused'));
    }

    #[Test]
    public function a_change_of_an_entry_catalog_does_not_know_is_not_found(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 404], ['http_code' => 404]);

        $this->expectException(ModuleRefused::class);
        $this->controller()->publish($this->form([], 'change-catalog-entry'), self::ENTRY);
    }

    #[Test]
    public function a_change_without_the_form_s_token_is_not_sent(): void
    {
        foreach (['publish', 'withdraw'] as $change) {
            try {
                $this->controller()->{$change}($this->form([], 'draft-catalog-entry'), self::ENTRY);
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

    private function controller(): CatalogController
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->asked[] = [$method, $url, $options['body'] ?? null];

            return array_shift($this->answers) ?? throw new \LogicException('Catalog was asked more than the test answers');
        });
        $routes = new RouteCollection();
        $routes->add('entry', new Route('/catalog/entries/{entryId}'));
        $twig = new Environment(new ArrayLoader([
            'catalog/offer.html.twig' => '{{ channel }}|{{ locale }}|{{ offer|length }}|{{ refused ? refused.status }}',
            'catalog/product.html.twig' => '{{ productId }}|{{ entries|length }}',
            'catalog/new.html.twig' => '{{ form.entryId }}|{{ form.product }}|{{ refused ? refused.message }}',
            'catalog/entry.html.twig' => '{{ entry.status }}',
        ]), ['strict_variables' => true]);

        return new CatalogController(
            new Modules($http, $this->session->tokens(), ['catalog' => 'http://catalog-api:8080']),
            $twig,
            new UrlGenerator($routes, new RequestContext()),
            $this->csrf,
            new MockClock('2026-12-17 10:30:00', new \DateTimeZone('Europe/Warsaw')),
        );
    }
}
