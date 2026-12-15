<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\SignIn;

use ArchIM\DemoApp\SignIn\SignOutAtTheProvider;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Http\Event\LogoutEvent;

final class SignOutAtTheProviderTest extends TestCase
{
    protected function tearDown(): void
    {
        AccessToken::resetTimeNow();
    }

    #[Test]
    public function signing_out_ends_the_session_at_the_provider_and_comes_back_to_the_first_page(): void
    {
        $session = new Session(Provider::keycloak()->provider);
        $session->tokens()->keep(new AccessToken(['access_token' => 'a', 'id_token' => 'the-id-token']));
        $event = new LogoutEvent(new Request(), null);

        $this->listener($session)($event);

        $response = $event->getResponse();
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('http://localhost:55480/realms/archim/protocol/openid-connect/logout?' . http_build_query([
            'id_token_hint' => 'the-id-token',
            'post_logout_redirect_uri' => 'http://localhost:55090/',
        ]), $response->getTargetUrl());
        self::assertNull($session->tokens()->idToken(), 'the tokens are forgotten');
    }

    #[Test]
    public function without_a_sign_in_signing_out_comes_back_to_the_first_page(): void
    {
        $session = new Session(Provider::keycloak()->provider);
        $event = new LogoutEvent(new Request(), null);

        $this->listener($session)($event);

        $response = $event->getResponse();
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('http://localhost:55090/', $response->getTargetUrl());
    }

    private function listener(Session $session): SignOutAtTheProvider
    {
        $routes = new RouteCollection();
        $routes->add('home', new Route('/'));

        return new SignOutAtTheProvider($session->tokens(), $session->clients, new UrlGenerator($routes, new RequestContext(host: 'localhost', httpPort: 55090)));
    }
}
