<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Modules;

use ArchIM\DemoApp\Modules\ModuleRefused;
use ArchIM\DemoApp\Modules\Modules;
use ArchIM\DemoApp\Modules\ModuleUnreachable;
use ArchIM\DemoApp\SignIn\SignInRequired;
use ArchIM\DemoApp\Tests\SignIn\Provider;
use ArchIM\DemoApp\Tests\SignIn\Session;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ModulesTest extends TestCase
{
    protected function tearDown(): void
    {
        AccessToken::resetTimeNow();
    }

    #[Test]
    public function a_module_is_called_at_its_address_with_the_person_s_access_token(): void
    {
        $http = new MockHttpClient(new JsonMockResponse(['accountId' => 'a1', 'status' => 'active']));

        $account = $this->modules($http)->get('access', '/access/v1/me', ['detail' => 'all']);

        self::assertSame(['accountId' => 'a1', 'status' => 'active'], $account);
        self::assertSame(1, $http->getRequestsCount());
    }

    #[Test]
    public function the_request_names_the_module_s_address_path_query_and_token(): void
    {
        $seen = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$seen): JsonMockResponse {
            $seen = [$method, $url, $options['normalized_headers']['authorization'][0] ?? null];

            return new JsonMockResponse([]);
        });

        $this->modules($http)->get('access', '/access/v1/me', ['detail' => 'all']);

        self::assertSame(['GET', 'http://access-api:8080/access/v1/me?detail=all', 'Authorization: Bearer the-token'], $seen);
    }

    #[Test]
    public function a_refusal_of_a_module_carries_its_status_and_problem(): void
    {
        $http = new MockHttpClient(new JsonMockResponse(['type' => 'account-not-known', 'title' => 'Not known', 'detail' => 'The account is not known yet'], ['http_code' => 403]));

        try {
            $this->modules($http)->get('access', '/access/v1/me');
            self::fail('a refusal is not an answer');
        } catch (ModuleRefused $refused) {
            self::assertSame(['access', 403, 'account-not-known'], [$refused->module, $refused->status, $refused->type()]);
            self::assertSame('access answered 403: The account is not known yet', $refused->getMessage());
        }
    }

    #[Test]
    public function a_module_the_demo_has_no_address_of_is_not_called(): void
    {
        $http = new MockHttpClient([]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('The demo knows no address of party');
        $this->modules($http)->get('party', '/party/v1/parties');
    }

    #[Test]
    public function a_resource_is_put_as_json_and_answered_as_it_is_now(): void
    {
        $seen = [];
        $http = new MockHttpClient(static function (string $method, string $url, array $options) use (&$seen): JsonMockResponse {
            $seen = [$method, $url, $options['normalized_headers']['authorization'][0] ?? null, $options['body'] ?? null];

            return new JsonMockResponse(['partyId' => 'p1', 'kind' => 'person'], ['http_code' => 201]);
        });

        $party = $this->modules($http)->put('access', '/party/v1/parties/p1', ['kind' => 'person', 'firstName' => 'Ewa']);

        self::assertSame(['partyId' => 'p1', 'kind' => 'person'], $party);
        self::assertSame(['PUT', 'http://access-api:8080/party/v1/parties/p1', 'Authorization: Bearer the-token', '{"kind":"person","firstName":"Ewa"}'], $seen);
    }

    #[Test]
    public function an_access_token_a_module_does_not_accept_ends_the_sign_in(): void
    {
        $session = new Session(Provider::keycloak()->provider);
        $session->tokens()->keep(new AccessToken(['access_token' => 'revoked', 'expires' => $session->in(300), 'id_token' => 'id']));
        $modules = new Modules(new MockHttpClient(new JsonMockResponse(['type' => 'about:blank', 'status' => 401], ['http_code' => 401])), $session->tokens(), ['access' => 'http://access-api:8080']);

        try {
            $modules->get('access', '/access/v1/me');
            self::fail('a token the module does not accept lets nobody in');
        } catch (SignInRequired $required) {
            self::assertSame('access did not accept the access token', $required->getMessage());
        }
        self::assertNull($session->tokens()->idToken(), 'the tokens are forgotten');
    }

    #[Test]
    public function a_resource_is_deleted_with_the_access_token(): void
    {
        $asked = [];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$asked): MockResponse {
            $asked[] = [$method, $url, $options['normalized_headers']['authorization'][0] ?? null];

            return new MockResponse('', ['http_code' => 204]);
        });

        self::assertSame([], $this->modules($http)->delete('access', '/crm/v1/interactions/i1'));
        self::assertSame('DELETE', $asked[0][0]);
        self::assertStringEndsWith('/crm/v1/interactions/i1', $asked[0][1]);
        self::assertStringStartsWith('Authorization: Bearer ', (string) $asked[0][2]);
    }

    #[Test]
    public function a_change_answered_with_no_content_is_answered_with_nothing(): void
    {
        $http = new MockHttpClient(new MockResponse('', ['http_code' => 204]));

        self::assertSame([], $this->modules($http)->put('access', '/catalog/v1/entries/e1/publication', []));
    }

    #[Test]
    public function a_module_that_cannot_be_reached_says_which(): void
    {
        $http = new MockHttpClient(new MockResponse(info: ['error' => 'Could not resolve host: party-api']));

        try {
            $this->modules($http)->get('access', '/access/v1/me');
            self::fail('an unreachable module answers nothing');
        } catch (ModuleUnreachable $unreachable) {
            self::assertSame('access', $unreachable->module);
            self::assertSame('access cannot be reached', $unreachable->getMessage());
        }
    }

    private function modules(MockHttpClient $http): Modules
    {
        $session = new Session(Provider::keycloak()->provider);
        $session->tokens()->keep(new AccessToken(['access_token' => 'the-token', 'expires' => $session->in(300)]));

        return new Modules($http, $session->tokens(), ['access' => 'http://access-api:8080/']);
    }
}
