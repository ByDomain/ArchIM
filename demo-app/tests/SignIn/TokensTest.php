<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\SignIn;

use ArchIM\DemoApp\SignIn\SignInRequired;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TokensTest extends TestCase
{
    protected function tearDown(): void
    {
        AccessToken::resetTimeNow();
    }

    #[Test]
    public function an_access_token_far_from_its_end_is_used_as_it_is(): void
    {
        $provider = Provider::keycloak();
        $session = new Session($provider->provider);
        $session->tokens()->keep(new AccessToken(['access_token' => 'first', 'refresh_token' => 'r', 'expires' => $session->in(31), 'id_token' => 'id']));

        self::assertSame('first', $session->tokens()->accessToken());
        self::assertSame('id', $session->tokens()->idToken());
        self::assertCount(0, $provider->requests(), 'nothing asked of the provider');
    }

    /** A token ending within 30 seconds would end on its way to a module. */
    #[Test]
    public function an_access_token_close_to_its_end_is_refreshed_keeping_what_the_refresh_does_not_give(): void
    {
        $provider = Provider::keycloak(Provider::json(['access_token' => 'second', 'expires_in' => 300]), Provider::json(['access_token' => 'third', 'expires_in' => 300]));
        $session = new Session($provider->provider);
        $session->tokens()->keep(new AccessToken(['access_token' => 'first', 'refresh_token' => 'r', 'expires' => $session->in(30), 'id_token' => 'id']));

        self::assertSame('second', $session->tokens()->accessToken());
        self::assertSame('second', $session->tokens()->accessToken(), 'the refreshed token is kept');
        self::assertSame('id', $session->tokens()->idToken());
        self::assertCount(2, $provider->requests(), 'the discovery document and one refresh');
        parse_str((string) $provider->requests()[1]->getBody(), $refresh);
        self::assertEquals(['grant_type' => 'refresh_token', 'refresh_token' => 'r', 'client_id' => 'archim-demo', 'client_secret' => 'secret', 'redirect_uri' => 'http://localhost:55090/sign-in/callback'], $refresh);

        $session->later(271);
        self::assertSame('third', $session->tokens()->accessToken(), 'the refresh token the provider gave at sign-in refreshes again');
        parse_str((string) $provider->requests()[2]->getBody(), $again);
        self::assertSame('r', $again['refresh_token'] ?? null);
    }

    #[Test]
    public function a_refresh_the_provider_refuses_ends_the_sign_in(): void
    {
        $provider = Provider::keycloak(Provider::json(['error' => 'invalid_grant', 'error_description' => 'Session not active'], 400));
        $session = new Session($provider->provider);
        $session->tokens()->keep(new AccessToken(['access_token' => 'first', 'refresh_token' => 'r', 'expires' => $session->in(-1), 'id_token' => 'id']));

        try {
            $session->tokens()->accessToken();
            self::fail('a refused refresh lets nobody call the modules');
        } catch (SignInRequired $required) {
            self::assertStringContainsString('Session not active', $required->getMessage());
        }
        self::assertNull($session->tokens()->idToken(), 'the tokens are forgotten');
    }

    #[Test]
    public function an_access_token_ended_without_a_refresh_token_ends_the_sign_in(): void
    {
        $session = new Session(Provider::keycloak()->provider);
        $session->tokens()->keep(new AccessToken(['access_token' => 'first', 'expires' => $session->in(-1)]));

        $this->expectException(SignInRequired::class);
        $session->tokens()->accessToken();
    }

    #[Test]
    public function nobody_signed_in_has_no_access_token(): void
    {
        $session = new Session(Provider::keycloak()->provider);

        self::assertNull($session->tokens()->idToken());
        $this->expectException(SignInRequired::class);
        $session->tokens()->accessToken();
    }
}
