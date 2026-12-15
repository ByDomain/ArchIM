<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\SignIn;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * Signing out ends the session at the provider too: the browser is sent to its end of session with the sign-in's ID
 * token, and back to the demo's first page. It runs before the session is invalidated, while the tokens are still
 * there.
 */
#[AsEventListener(priority: 64)]
final readonly class SignOutAtTheProvider
{
    public function __construct(
        private Tokens $tokens,
        private ClientRegistry $clients,
        private UrlGeneratorInterface $urls,
    ) {}

    public function __invoke(LogoutEvent $event): void
    {
        $back = $this->urls->generate('home', [], UrlGeneratorInterface::ABSOLUTE_URL);
        $idToken = $this->tokens->idToken();
        $this->tokens->forget();
        if ($idToken === null) {
            $event->setResponse(new RedirectResponse($back));

            return;
        }
        $provider = $this->clients->getClient('provider')->getOAuth2Provider();
        \assert($provider instanceof OpenIdConnectProvider);
        $event->setResponse(new RedirectResponse($provider->endSessionUrl() . '?' . http_build_query([
            'id_token_hint' => $idToken,
            'post_logout_redirect_uri' => $back,
        ])));
    }
}
