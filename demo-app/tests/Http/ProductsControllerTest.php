<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Http;

use ArchIM\DemoApp\Http\ProductsController;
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

final class ProductsControllerTest extends TestCase
{
    private const string PRODUCT = '0d6f1c2a-7b3e-4f5a-8c9d-1e2f3a4b5c6d';

    /** @var list<array{string, string, string|null}> what the demo asked of Product: method, address, body */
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
    public function the_definitions_valid_now_are_found_by_the_name_and_kind_given(): void
    {
        $this->answers[] = new JsonMockResponse(['definitions' => [['productId' => 'p1']]]);

        $response = $this->controller()->search(new Request(['name' => ' Pen ', 'kind' => 'PRODUCT_TYPE']));

        self::assertSame('1|', $response->getContent());
        self::assertSame([['GET', 'http://product-api:8080/product/v1/definitions?name=Pen&kind=PRODUCT_TYPE', null]], $this->asked);
    }

    #[Test]
    public function without_a_name_or_a_kind_product_knows_every_definition_valid_now_is_found(): void
    {
        $this->answers[] = new JsonMockResponse(['definitions' => []]);

        $this->controller()->search(new Request(['name' => ' ', 'kind' => 'robot']));

        self::assertSame('http://product-api:8080/product/v1/definitions', $this->asked[0][1]);
    }

    #[Test]
    public function a_search_product_refuses_shows_its_problem(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 400, 'detail' => 'Malformed'], ['http_code' => 400]);

        self::assertSame('0|400', $this->controller()->search(new Request(['name' => 'Pen']))->getContent());
    }

    #[Test]
    public function a_search_product_does_not_allow_is_a_page_product_refused(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 403], ['http_code' => 403]);

        $this->expectException(ModuleRefused::class);
        $this->controller()->search(new Request());
    }

    #[Test]
    public function a_product_type_is_drafted_under_the_id_of_its_form_and_shown(): void
    {
        $this->answers[] = new JsonMockResponse([], ['http_code' => 201]);

        $response = $this->controller()->define($this->form(['productId' => self::PRODUCT, 'name' => 'Pen', 'trackingStrategy' => 'IDENTICAL'], 'define-product-type'));

        self::assertSame('PUT', $this->asked[0][0]);
        self::assertSame('http://product-api:8080/product/v1/definitions/' . self::PRODUCT . '/draft', $this->asked[0][1]);
        self::assertStringContainsString('"id":{"type":"UUID","value":"' . self::PRODUCT . '"},"name":"Pen"', (string) $this->asked[0][2]);
        self::assertSame([303, '/products/' . self::PRODUCT], [$response->getStatusCode(), $response->headers->get('Location')]);
    }

    #[Test]
    public function a_draft_product_refuses_shows_the_form_again_with_its_problem(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 422, 'detail' => 'name must not be blank'], ['http_code' => 422]);

        $response = $this->controller()->define($this->form(['productId' => self::PRODUCT, 'description' => 'kept'], 'define-product-type'));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(self::PRODUCT . '|kept|product answered 422: name must not be blank', $response->getContent());
    }

    #[Test]
    public function a_draft_without_the_form_s_token_or_id_is_not_sent(): void
    {
        foreach ([$this->form(['productId' => self::PRODUCT], 'publish-product'), $this->form(['productId' => 'pen'], 'define-product-type')] as $request) {
            try {
                $this->controller()->define($request);
                self::fail('nothing is defined');
            } catch (BadRequestHttpException) {
            }
        }
        self::assertSame([], $this->asked);
    }

    #[Test]
    public function a_draft_is_published_as_valid_from_now(): void
    {
        $this->answers[] = new JsonMockResponse([], ['http_code' => 201]);

        $response = $this->controller()->publish($this->form([], 'publish-product'), 'pen?p-100');

        self::assertSame([['POST', 'http://product-api:8080/product/v1/definitions/pen%3Fp-100/versions', '{"validFrom":"2026-12-16T09:30:00.000000+00:00"}']], $this->asked);
        self::assertSame([303, '/products/pen%3Fp-100'], [$response->getStatusCode(), $response->headers->get('Location')]);
    }

    #[Test]
    public function a_publication_product_refuses_is_told_on_the_definition_s_page(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 422, 'detail' => 'Definition pen has no draft.'], ['http_code' => 422]);

        $response = $this->controller()->publish($this->form([], 'publish-product'), 'pen');

        self::assertSame(303, $response->getStatusCode());
        self::assertSame(['Product refused the publication: Definition pen has no draft.'], $this->session->session->getFlashBag()->get('refused'));
    }

    #[Test]
    public function a_publication_without_the_form_s_token_is_not_sent(): void
    {
        $this->expectException(BadRequestHttpException::class);
        try {
            $this->controller()->publish($this->form([], 'define-product-type'), 'pen');
        } finally {
            self::assertSame([], $this->asked);
        }
    }

    #[Test]
    public function a_definition_is_shown_with_its_versions_the_version_valid_now_and_its_draft(): void
    {
        $this->answers = [
            new JsonMockResponse(['versions' => [['versionNumber' => 1]]]),
            new JsonMockResponse(['versionNumber' => 1]),
            new JsonMockResponse(['name' => 'Pen']),
        ];

        $response = $this->controller()->product('pen');

        self::assertSame('1|1|Pen', $response->getContent());
        self::assertSame(['http://product-api:8080/product/v1/definitions/pen/versions', 'http://product-api:8080/product/v1/definitions/pen', 'http://product-api:8080/product/v1/definitions/pen/draft'], array_column($this->asked, 1));
    }

    /** A definition's id is the client's text (`TEXT`): it goes into Product's addresses encoded. */
    #[Test]
    public function a_definition_is_read_at_its_id_encoded(): void
    {
        $this->answers = [new JsonMockResponse(['versions' => []]), new JsonMockResponse([]), new JsonMockResponse([])];

        $this->controller()->product('pen?p-100');

        self::assertSame('http://product-api:8080/product/v1/definitions/pen%3Fp-100/versions', $this->asked[0][1]);
    }

    #[Test]
    public function a_definition_without_a_version_valid_now_or_a_draft_is_shown_without_them(): void
    {
        $this->answers = [
            new JsonMockResponse(['versions' => []]),
            new JsonMockResponse(['status' => 404], ['http_code' => 404]),
            new JsonMockResponse(['status' => 404], ['http_code' => 404]),
        ];

        self::assertSame('0|-|-', $this->controller()->product('pen')->getContent());
    }

    #[Test]
    public function a_definition_product_does_not_know_is_not_found(): void
    {
        $this->answers[] = new JsonMockResponse(['status' => 404], ['http_code' => 404]);

        try {
            $this->controller()->product('pen');
            self::fail('an unknown definition has no page');
        } catch (ModuleRefused $refused) {
            self::assertSame(404, $refused->status);
        }
    }

    #[Test]
    public function another_refusal_reading_the_draft_is_a_page_product_refused(): void
    {
        $this->answers = [new JsonMockResponse(['versions' => []]), new JsonMockResponse(['status' => 404], ['http_code' => 404]), new JsonMockResponse(['status' => 403], ['http_code' => 403])];

        $this->expectException(ModuleRefused::class);
        $this->controller()->product('pen');
    }

    /** @param array<string, mixed> $fields */
    private function form(array $fields, string $tokenId): Request
    {
        $request = new Request(request: [...$fields, '_csrf_token' => $this->csrf->getToken($tokenId)->getValue()]);
        $request->setSession($this->session->session);

        return $request;
    }

    private function controller(): ProductsController
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): JsonMockResponse {
            $this->asked[] = [$method, $url, $options['body'] ?? null];

            return array_shift($this->answers) ?? throw new \LogicException('Product was asked more than the test answers');
        });
        $routes = new RouteCollection();
        $routes->add('product', new Route('/products/{productId}', requirements: ['productId' => '[^/]+']));
        $twig = new Environment(new ArrayLoader([
            'products/search.html.twig' => '{{ definitions|length }}|{{ refused ? refused.status }}',
            'products/new.html.twig' => '{{ form.productId }}|{{ form.description }}|{{ refused ? refused.message }}',
            'products/product.html.twig' => '{{ versions|length }}|{{ current ? current.versionNumber : "-" }}|{{ draft ? draft.name : "-" }}',
        ]), ['strict_variables' => true]);

        return new ProductsController(
            new Modules($http, $this->session->tokens(), ['product' => 'http://product-api:8080']),
            $twig,
            new UrlGenerator($routes, new RequestContext()),
            $this->csrf,
            new MockClock('2026-12-16 10:30:00', new \DateTimeZone('Europe/Warsaw')),
        );
    }
}
