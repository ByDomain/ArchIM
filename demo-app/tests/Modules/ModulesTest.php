<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Modules;

use ArchIM\DemoApp\Modules\ModuleRefused;
use ArchIM\DemoApp\Modules\Modules;
use ArchIM\DemoApp\Tests\SignIn\Provider;
use ArchIM\DemoApp\Tests\SignIn\Session;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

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

    private function modules(MockHttpClient $http): Modules
    {
        $session = new Session(Provider::keycloak()->provider);
        $session->tokens()->keep(new AccessToken(['access_token' => 'the-token', 'expires' => $session->in(300)]));

        return new Modules($http, $session->tokens(), ['access' => 'http://access-api:8080/']);
    }
}
