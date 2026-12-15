<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Http;

use ArchIM\DemoApp\Http\PartiesController;
use ArchIM\DemoApp\Modules\ModuleRefused;
use ArchIM\DemoApp\Modules\Modules;
use ArchIM\DemoApp\Tests\SignIn\Provider;
use ArchIM\DemoApp\Tests\SignIn\Session;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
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

final class PartiesControllerTest extends TestCase
{
    private const string PARTY = '5b1e0f6a-2c4d-4e8f-9a1b-3c5d7e9f0a2b';

    /** @var list<array{string, string, string|null}> what the demo asked of Party: method, address, body */
    private array $asked = [];

    /** @var list<JsonMockResponse> */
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
    public function nothing_is_asked_of_party_before_a_name_is_given(): void
    {
        $response = $this->controller()->search(new Request(['name' => ' ']));

        self::assertSame('none|', $response->getContent());
        self::assertSame([], $this->asked);
    }

    #[Test]
    public function parties_are_found_by_the_name_and_the_kind_given(): void
    {
        $this->answers[] = new JsonMockResponse(['parties' => [['partyId' => 'p1'], ['partyId' => 'p2']]]);

        $response = $this->controller()->search(new Request(['name' => ' Nowak ', 'kind' => 'organization']));

        self::assertSame('2|', $response->getContent());
        self::assertSame([['GET', 'http://party-api:8080/party/v1/parties?name=Nowak&kind=organization', null]], $this->asked);
    }

    #[Test]
    public function a_kind_party_does_not_know_is_not_asked_for(): void
    {
        $this->answers[] = new JsonMockResponse(['parties' => []]);

        $this->controller()->search(new Request(['name' => 'Nowak', 'kind' => 'robot']));

        self::assertSame('http://party-api:8080/party/v1/parties?name=Nowak', $this->asked[0][1]);
    }

    #[Test]
    public function a_search_party_refuses_shows_its_problem(): void
    {
        $this->answers[] = new JsonMockResponse(['type' => 'invalid', 'title' => 'Invalid', 'status' => 422], ['http_code' => 422]);

        $response = $this->controller()->search(new Request(['name' => 'Nowak']));

        self::assertSame('none|422', $response->getContent());
    }

    #[Test]
    public function a_search_party_does_not_allow_is_a_page_party_refused(): void
    {
        $this->answers[] = new JsonMockResponse(['type' => 'account-not-known', 'status' => 403], ['http_code' => 403]);

        $this->expectException(ModuleRefused::class);
        $this->controller()->search(new Request(['name' => 'Nowak']));
    }

    #[Test]
    public function a_party_is_registered_under_the_id_of_its_form_and_shown(): void
    {
        $this->answers[] = new JsonMockResponse(['partyId' => self::PARTY], ['http_code' => 201]);

        $response = $this->controller()->register($this->registration(['kind' => 'person', 'firstName' => 'Ewa', 'lastName' => 'Nowak', 'roles' => ['client']]));

        self::assertSame([['PUT', 'http://party-api:8080/party/v1/parties/' . self::PARTY, '{"kind":"person","firstName":"Ewa","lastName":"Nowak","roles":["client"]}']], $this->asked);
        self::assertSame(303, $response->getStatusCode());
        self::assertSame('/parties/' . self::PARTY, $response->headers->get('Location'));
    }

    /** A double click, or a browser sending the form again after a lost answer: Party answers the party as it is. */
    #[Test]
    public function a_form_sent_twice_registers_one_party(): void
    {
        $this->answers = [new JsonMockResponse([], ['http_code' => 201]), new JsonMockResponse([], ['http_code' => 200])];

        $first = $this->controller()->register($this->registration(['kind' => 'person', 'firstName' => 'Ewa', 'lastName' => 'Nowak']));
        $second = $this->controller()->register($this->registration(['kind' => 'person', 'firstName' => 'Ewa', 'lastName' => 'Nowak']));

        self::assertSame($this->asked[0], $this->asked[1]);
        self::assertSame([303, '/parties/' . self::PARTY], [$first->getStatusCode(), $first->headers->get('Location')]);
        self::assertSame([303, '/parties/' . self::PARTY], [$second->getStatusCode(), $second->headers->get('Location')]);
    }

    #[Test]
    public function each_form_shown_has_an_id_of_its_own(): void
    {
        $first = (string) $this->controller()->new()->getContent();
        $second = (string) $this->controller()->new()->getContent();

        self::assertMatchesRegularExpression('#^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\|#', $first);
        self::assertNotSame($first, $second);
    }

    #[Test]
    public function a_form_naming_no_id_registers_nothing(): void
    {
        try {
            $this->controller()->register($this->registration(['kind' => 'person', 'partyId' => 'not-a-uuid']));
            self::fail('a registration under no id is not sent');
        } catch (BadRequestHttpException) {
            self::assertSame([], $this->asked);
        }
    }

    #[Test]
    public function a_registration_party_refuses_shows_the_form_again_with_its_problem(): void
    {
        $this->answers[] = new JsonMockResponse(['type' => 'invalid-registered-identifier', 'status' => 422, 'detail' => 'Not a PESEL'], ['http_code' => 422]);

        $response = $this->controller()->register($this->registration(['kind' => 'person', 'firstName' => 'Ewa', 'identifierValue' => '1']));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(self::PARTY . '|Ewa|party answered 422: Not a PESEL', $response->getContent(), 'the form keeps its id');
    }

    #[Test]
    public function a_registration_without_the_form_s_token_is_not_sent(): void
    {
        $request = new Request(request: ['kind' => 'person', '_csrf_token' => 'forged']);

        try {
            $this->controller()->register($request);
            self::fail('a form of another page registers nothing');
        } catch (BadRequestHttpException) {
            self::assertSame([], $this->asked);
        }
    }

    #[Test]
    public function a_party_is_shown_with_its_addresses(): void
    {
        $this->answers = [new JsonMockResponse(['partyId' => 'p1']), new JsonMockResponse(['addresses' => [['addressId' => 'a1']]])];

        $response = $this->controller()->party('8d5f4b0e-3a2c-4c1e-9b7a-6f0e2d1c3b4a');

        self::assertSame('p1|1', $response->getContent());
        self::assertSame([
            ['GET', 'http://party-api:8080/party/v1/parties/8d5f4b0e-3a2c-4c1e-9b7a-6f0e2d1c3b4a', null],
            ['GET', 'http://party-api:8080/party/v1/parties/8d5f4b0e-3a2c-4c1e-9b7a-6f0e2d1c3b4a/addresses', null],
        ], $this->asked);
    }

    /** @param array<string, mixed> $form */
    private function registration(array $form): Request
    {
        return new Request(request: ['partyId' => self::PARTY, ...$form, '_csrf_token' => $this->csrf->getToken('register-party')->getValue()]);
    }

    private function controller(): PartiesController
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): JsonMockResponse {
            $this->asked[] = [$method, $url, $options['body'] ?? null];

            return array_shift($this->answers) ?? throw new \LogicException('Party was asked more than the test answers');
        });
        $routes = new RouteCollection();
        $routes->add('party', new Route('/parties/{partyId}'));
        $twig = new Environment(new ArrayLoader([
            'parties/search.html.twig' => '{{ parties is null ? "none" : parties|length }}|{{ refused ? refused.status }}',
            'parties/new.html.twig' => '{{ form.partyId }}|{{ form.firstName }}|{{ refused ? refused.message }}',
            'parties/party.html.twig' => '{{ party.partyId }}|{{ addresses|length }}',
        ]), ['strict_variables' => true]);

        return new PartiesController(
            new Modules($http, $this->session->tokens(), ['party' => 'http://party-api:8080']),
            $twig,
            new UrlGenerator($routes, new RequestContext()),
            $this->csrf,
        );
    }
}
