<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\SignIn;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Security\Authenticator\OAuth2Authenticator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;
use Symfony\Component\Security\Http\Util\TargetPathTrait;
use Twig\Environment;

/**
 * The end of a sign-in: the provider sends the browser back with a code, which the demo exchanges for the person's
 * tokens (authorization code with PKCE, as a confidential client), keeps them in the session and asks the provider who
 * the person is. Someone not signed in is sent to sign in first, and back to the page they asked for afterwards.
 */
final class SignInAuthenticator extends OAuth2Authenticator implements AuthenticationEntryPointInterface
{
    use TargetPathTrait;

    public function __construct(
        private readonly ClientRegistry $clients,
        private readonly Tokens $tokens,
        private readonly UrlGeneratorInterface $urls,
        private readonly Environment $twig,
    ) {}

    public function supports(Request $request): bool
    {
        return $request->attributes->get('_route') === 'sign_in_callback';
    }

    public function authenticate(Request $request): Passport
    {
        $client = $this->clients->getClient('provider');
        $token = $this->fetchAccessToken($client);
        $owner = $client->fetchUserFromToken($token)->toArray();
        $subject = $owner['sub'] ?? null;
        if (!\is_string($subject) || $subject === '') {
            throw new CustomUserMessageAuthenticationException('The provider named nobody signed in');
        }
        $name = $owner['name'] ?? $owner['preferred_username'] ?? $subject;
        $person = new SignedInPerson($subject, \is_string($name) ? $name : $subject);
        $this->tokens->keep($token);

        return new SelfValidatingPassport(new UserBadge($person->subject, static fn(): SignedInPerson => $person));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): Response
    {
        return new RedirectResponse($this->getTargetPath($request->getSession(), $firewallName) ?? $this->urls->generate('home'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        $this->tokens->forget();

        return new Response($this->twig->render('sign-in-failed.html.twig', ['reason' => $exception->getMessageKey()]), Response::HTTP_UNAUTHORIZED);
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new RedirectResponse($this->urls->generate('sign_in'));
    }
}
