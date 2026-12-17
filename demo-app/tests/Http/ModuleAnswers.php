<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Http;

use ArchIM\DemoApp\Modules\Modules;
use ArchIM\DemoApp\Tests\SignIn\Provider;
use ArchIM\DemoApp\Tests\SignIn\Session;
use League\OAuth2\Client\Token\AccessToken;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;

/**
 * A signed-in session whose module answers what a test lines up, recording what the demo asked of it, and the forms
 * the demo's pages send, with their tokens.
 */
trait ModuleAnswers
{
    /** @var list<array{string, string, string|null}> what the demo asked of the module: method, address, body */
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

    /** @param array<string, string> $addresses */
    private function modules(array $addresses): Modules
    {
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->asked[] = [$method, $url, $options['body'] ?? null];

            return array_shift($this->answers) ?? throw new \LogicException('The module was asked more than the test answers');
        });

        return new Modules($http, $this->session->tokens(), $addresses);
    }

    /** @param array<string, mixed> $fields */
    private function form(array $fields, string $tokenId): Request
    {
        $request = new Request(request: [...$fields, '_csrf_token' => $this->csrf->getToken($tokenId)->getValue()]);
        $request->setSession($this->session->session);

        return $request;
    }

    /** @return array<string, list<string>> */
    private function flashes(): array
    {
        return $this->session->session->getFlashBag()->all();
    }
}
