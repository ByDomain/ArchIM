<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\SignIn;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Token\AccessToken;
use League\OAuth2\Client\Token\AccessTokenInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The tokens of the person signed in, kept in their session on the demo's server, never in the browser (ADR 0019).
 * An access token close to its end is refreshed before it is used, so that a call to a module never carries one that
 * expires on the way; a refresh the provider refuses ends the sign-in.
 */
final readonly class Tokens
{
    private const string SESSION_KEY = 'demo.tokens';

    /** How long before its end an access token is refreshed. */
    private const int MARGIN = 30;

    public function __construct(
        private RequestStack $requests,
        private ClientRegistry $clients,
        private ClockInterface $clock,
    ) {}

    public function keep(AccessTokenInterface $token): void
    {
        $this->requests->getSession()->set(self::SESSION_KEY, $token->jsonSerialize());
    }

    /** The access token to call the modules with, refreshed when it is about to end. */
    public function accessToken(): string
    {
        $token = $this->held();
        $expires = $token->getExpires();
        if ($expires !== null && $expires - self::MARGIN <= $this->clock->now()->getTimestamp()) {
            $token = $this->refreshed($token);
        }

        return $token->getToken();
    }

    /** The ID token of the sign-in, for signing out at the provider; none once the tokens are gone. */
    public function idToken(): ?string
    {
        $values = $this->requests->getSession()->get(self::SESSION_KEY);
        $idToken = \is_array($values) ? ($values['id_token'] ?? null) : null;

        return \is_string($idToken) && $idToken !== '' ? $idToken : null;
    }

    public function forget(): void
    {
        $this->requests->getSession()->remove(self::SESSION_KEY);
    }

    private function held(): AccessToken
    {
        $values = $this->requests->getSession()->get(self::SESSION_KEY);
        if (!\is_array($values) || !\is_string($values['access_token'] ?? null)) {
            throw new SignInRequired('Nobody is signed in');
        }

        return new AccessToken($values);
    }

    private function refreshed(AccessToken $token): AccessToken
    {
        $refreshToken = $token->getRefreshToken();
        if ($refreshToken === null) {
            $this->forget();

            throw new SignInRequired('The access token ended and cannot be refreshed');
        }
        try {
            $fresh = $this->clients->getClient('provider')->refreshAccessToken($refreshToken);
        } catch (IdentityProviderException $refused) {
            $this->forget();

            throw new SignInRequired('The provider refused to refresh the access token: ' . $refused->getMessage(), 0, $refused);
        }
        // a provider may answer a refresh without a new refresh token or ID token: the ones held stay valid
        $values = $fresh->jsonSerialize() + ['refresh_token' => $refreshToken];
        if (($id = $this->idToken()) !== null) {
            $values += ['id_token' => $id];
        }
        $this->requests->getSession()->set(self::SESSION_KEY, $values);

        return new AccessToken($values);
    }
}
