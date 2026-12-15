<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Http;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The start of a sign-in: the browser goes to the provider, which sends it back to the callback with a code. */
final readonly class SignInController
{
    public function __construct(private ClientRegistry $clients) {}

    #[Route('/sign-in', name: 'sign_in', methods: ['GET'])]
    public function start(): Response
    {
        return $this->clients->getClient('provider')->redirect(['openid'], []);
    }

    /** Answered by the firewall's SignInAuthenticator, which ends the sign-in. */
    #[Route('/sign-in/callback', name: 'sign_in_callback', methods: ['GET'])]
    public function callback(): never
    {
        throw new \LogicException('The firewall ends a sign-in');
    }

    /** Answered by the firewall's logout, for a form of the demo's own (its CSRF token). */
    #[Route('/sign-out', name: 'sign_out', methods: ['POST'])]
    public function signOut(): never
    {
        throw new \LogicException('The firewall signs out');
    }
}
