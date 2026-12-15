<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\SignIn;

use ArchIM\DemoApp\SignIn\OpenIdConnectProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * A provider as the demo sees it, answering from a list of responses, its discovery document first; Keycloak's: the browser signs
 * in at localhost, the demo reaches it at keycloak:8080, as in compose.yaml.
 */
final class Provider
{
    public const string DISCOVERY = 'http://keycloak:8080/realms/archim';

    /** @var list<RequestInterface> */
    private array $recorded = [];

    public readonly OpenIdConnectProvider $provider;

    public function __construct(Response $discovery, Response ...$responses)
    {
        $stack = HandlerStack::create(new MockHandler([$discovery, ...$responses]));
        $stack->push(fn(callable $handler): callable => function (RequestInterface $request, array $options) use ($handler): mixed {
            $this->recorded[] = $request;

            return $handler($request, $options);
        });
        $this->provider = new OpenIdConnectProvider(
            ['clientId' => 'archim-demo', 'clientSecret' => 'secret', 'redirectUri' => 'http://localhost:55090/sign-in/callback', 'discovery' => self::DISCOVERY],
            ['httpClient' => new Client(['handler' => $stack])],
        );
    }

    /** @return list<RequestInterface> what the demo asked of the provider, in order */
    public function requests(): array
    {
        return $this->recorded;
    }

    public static function keycloak(Response ...$responses): self
    {
        return new self(self::discovery(), ...$responses);
    }

    public static function discovery(): Response
    {
        return self::json([
            'issuer' => 'http://localhost:55480/realms/archim',
            'authorization_endpoint' => 'http://localhost:55480/realms/archim/protocol/openid-connect/auth',
            'token_endpoint' => 'http://keycloak:8080/realms/archim/protocol/openid-connect/token',
            'userinfo_endpoint' => 'http://keycloak:8080/realms/archim/protocol/openid-connect/userinfo',
            'end_session_endpoint' => 'http://localhost:55480/realms/archim/protocol/openid-connect/logout',
        ]);
    }

    /** @param array<string, mixed> $body */
    public static function json(array $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($body, \JSON_THROW_ON_ERROR));
    }
}
