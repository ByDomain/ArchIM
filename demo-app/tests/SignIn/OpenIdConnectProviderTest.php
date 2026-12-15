<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\SignIn;

use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class OpenIdConnectProviderTest extends TestCase
{
    /** The browser is sent where the provider names it, the tokens are asked for where the demo reaches it. */
    #[Test]
    public function the_endpoints_are_those_the_discovery_document_names(): void
    {
        $provider = Provider::keycloak(Provider::json(['access_token' => 'a', 'expires_in' => 300]));

        $authorisation = $provider->provider->getAuthorizationUrl(['scope' => ['openid']]);
        $token = $provider->provider->getAccessToken('authorization_code', ['code' => 'c']);

        self::assertStringStartsWith('http://localhost:55480/realms/archim/protocol/openid-connect/auth?', $authorisation);
        self::assertStringContainsString('scope=openid', $authorisation);
        self::assertSame('a', $token->getToken());
        self::assertSame('http://keycloak:8080/realms/archim/.well-known/openid-configuration', (string) $provider->requests()[0]->getUri());
        self::assertSame('http://keycloak:8080/realms/archim/protocol/openid-connect/token', (string) $provider->requests()[1]->getUri());
        self::assertSame('http://localhost:55480/realms/archim/protocol/openid-connect/logout', $provider->provider->endSessionUrl());
        self::assertCount(2, $provider->requests(), 'the discovery document is read once');
    }

    #[Test]
    public function the_person_is_who_the_user_details_name(): void
    {
        $provider = Provider::keycloak(Provider::json(['sub' => '5f8c2a7e', 'name' => 'Anna Example']));

        $owner = $provider->provider->getResourceOwner(new AccessToken(['access_token' => 'a']));

        self::assertSame('5f8c2a7e', $owner->getId());
        self::assertSame('http://keycloak:8080/realms/archim/protocol/openid-connect/userinfo', (string) $provider->requests()[1]->getUri());
        self::assertSame('Bearer a', $provider->requests()[1]->getHeaderLine('Authorization'));
    }

    #[Test]
    public function a_refusal_of_the_provider_is_an_error_of_the_provider(): void
    {
        $provider = Provider::keycloak(Provider::json(['error' => 'invalid_grant', 'error_description' => 'Code not valid'], 400));

        $this->expectException(IdentityProviderException::class);
        $this->expectExceptionMessage('Code not valid');
        $provider->provider->getAccessToken('authorization_code', ['code' => 'c']);
    }

    #[Test]
    public function a_discovery_document_that_cannot_be_read_stops_the_sign_in(): void
    {
        $provider = new Provider(Provider::json(['error' => 'Realm does not exist'], 404));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('cannot be read at http://keycloak:8080/realms/archim/.well-known/openid-configuration: 404');
        $provider->provider->getBaseAuthorizationUrl();
    }

    #[Test]
    public function an_endpoint_the_discovery_document_does_not_name_stops_the_sign_in(): void
    {
        $provider = new Provider(Provider::json(['issuer' => 'http://localhost:55480/realms/archim']));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('names no end_session_endpoint');
        $provider->provider->endSessionUrl();
    }
}
