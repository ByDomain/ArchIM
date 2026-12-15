<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\SignIn;

use ArchIM\DemoApp\SignIn\OpenIdConnectProvider;
use ArchIM\DemoApp\SignIn\Tokens;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Client\OAuth2PKCEClient;
use League\OAuth2\Client\Token\AccessToken;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session as HttpSession;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * A browser's session on the demo's server, with the provider's client the demo signs in with, at a fixed moment: the
 * league's tokens count their `expires_in` from it too, until the test calls AccessToken::resetTimeNow().
 */
final class Session
{
    public const string NOW = '2026-12-15 12:00:00 UTC';

    public readonly HttpSession $session;

    public readonly RequestStack $requests;

    public readonly ClientRegistry $clients;

    public readonly MockClock $clock;

    public function __construct(OpenIdConnectProvider $provider)
    {
        $this->session = new HttpSession(new MockArraySessionStorage());
        $request = new Request();
        $request->setSession($this->session);
        $this->requests = new RequestStack();
        $this->requests->push($request);
        $container = new Container();
        $container->set('client', new OAuth2PKCEClient($provider, $this->requests));
        $this->clients = new ClientRegistry($container, ['provider' => 'client']);
        $this->clock = new MockClock(self::NOW);
        AccessToken::setTimeNow($this->clock->now()->getTimestamp());
    }

    /** Some seconds pass, for the demo and for the tokens the provider gives. */
    public function later(int $seconds): void
    {
        $this->clock->sleep($seconds);
        AccessToken::setTimeNow($this->clock->now()->getTimestamp());
    }

    public function tokens(): Tokens
    {
        return new Tokens($this->requests, $this->clients, $this->clock);
    }

    /** The moment, as a timestamp, a number of seconds from now. */
    public function in(int $seconds): int
    {
        return $this->clock->now()->getTimestamp() + $seconds;
    }
}
