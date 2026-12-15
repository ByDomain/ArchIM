<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\SignIn;

use GuzzleHttp\Exception\BadResponseException;
use League\OAuth2\Client\Provider\AbstractProvider;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Provider\GenericResourceOwner;
use League\OAuth2\Client\Token\AccessToken;
use League\OAuth2\Client\Tool\BearerAuthorizationTrait;
use Psr\Http\Message\ResponseInterface;

/**
 * The OpenID Connect provider the demo signs people in at, its endpoints taken from its discovery document
 * (`discovery`, the issuer's address or where the demo reaches the provider). The document is read once, when an
 * endpoint is first needed: the address of authorisation is the browser's, those of the tokens, the user's details and
 * the keys are the ones the demo reaches, as the provider names them.
 */
final class OpenIdConnectProvider extends AbstractProvider
{
    use BearerAuthorizationTrait;

    protected string $discovery = '';

    /** @var array<string, mixed>|null */
    private ?array $document = null;

    public function getBaseAuthorizationUrl(): string
    {
        return $this->endpoint('authorization_endpoint');
    }

    /** @param array<string, mixed> $params */
    public function getBaseAccessTokenUrl(array $params): string
    {
        return $this->endpoint('token_endpoint');
    }

    public function getResourceOwnerDetailsUrl(AccessToken $token): string
    {
        return $this->endpoint('userinfo_endpoint');
    }

    /** Where the browser signs out at the provider. */
    public function endSessionUrl(): string
    {
        return $this->endpoint('end_session_endpoint');
    }

    /** @return list<string> */
    protected function getDefaultScopes(): array
    {
        return ['openid'];
    }

    protected function getScopeSeparator(): string
    {
        return ' ';
    }

    /** @param array<string, mixed>|string $data */
    protected function checkResponse(ResponseInterface $response, $data): void
    {
        if ($response->getStatusCode() >= 400 || (\is_array($data) && isset($data['error']))) {
            $error = \is_array($data) ? (string) ($data['error_description'] ?? $data['error'] ?? $response->getReasonPhrase()) : $response->getReasonPhrase();

            throw new IdentityProviderException($error, $response->getStatusCode(), $data);
        }
    }

    /** @param array<string, mixed> $response */
    protected function createResourceOwner(array $response, AccessToken $token): GenericResourceOwner
    {
        return new GenericResourceOwner($response, 'sub');
    }

    private function endpoint(string $name): string
    {
        if ($this->document === null) {
            $address = rtrim($this->discovery, '/') . '/.well-known/openid-configuration';
            try {
                $response = $this->getResponse($this->getRequestFactory()->getRequest('GET', $address));
            } catch (BadResponseException $error) {
                $response = $error->getResponse();
            }
            $document = json_decode((string) $response->getBody(), true);
            if ($response->getStatusCode() !== 200 || !\is_array($document)) {
                throw new \RuntimeException(\sprintf('The provider\'s discovery document cannot be read at %s: %d', $address, $response->getStatusCode()));
            }
            $this->document = $document;
        }
        $endpoint = $this->document[$name] ?? null;
        if (!\is_string($endpoint) || $endpoint === '') {
            throw new \RuntimeException(\sprintf('The provider\'s discovery document names no %s', $name));
        }

        return $endpoint;
    }
}
