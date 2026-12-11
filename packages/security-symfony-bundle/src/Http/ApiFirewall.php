<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\Http;

use ArchIM\RuntimeSymfonyBundle\Http\Problem;
use ArchIM\SecuritySymfonyBundle\User\Caller;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\Authorization\AccessDeniedHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * How a module's API firewall answers a caller it does not let in, as `application/problem+json` (ADR 0007): the
 * application names it as the firewall's `entry_point`, `access_denied_handler` and the `access_token` authenticator's
 * `failure_handler`.
 *
 * - No access token: `401` with the `Bearer` challenge.
 * - A token that cannot be validated (signature, issuer, audience, expiry): `401` with `error="invalid_token"`
 *   (RFC 6750). Why it was refused is logged by the firewall, not told to the caller.
 * - A caller whose account the kernel's projection does not know yet: `403` with `account-not-known` (ADR 0017). A
 *   registration reaches a module once its public event is projected, so the client registers through Access and
 *   retries shortly after.
 * - A caller that may not do it: `403`, without a reason, so that the caller learns nothing of what it does not hold.
 */
final readonly class ApiFirewall implements AuthenticationEntryPointInterface, AuthenticationFailureHandlerInterface, AccessDeniedHandlerInterface
{
    public const string ACCOUNT_NOT_KNOWN = 'https://archim.bydomain/problem/account-not-known';

    public function __construct(private TokenStorageInterface $tokens) {}

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return Problem::of(new BearerTokenRequired())->response();
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return Problem::of(new BearerTokenRequired('The access token is invalid', 'invalid_token'))->response();
    }

    public function handle(Request $request, AccessDeniedException $accessDeniedException): Response
    {
        $caller = $this->tokens->getToken()?->getUser();
        if ($caller instanceof Caller && !$caller->known) {
            return new Problem(Response::HTTP_FORBIDDEN, self::ACCOUNT_NOT_KNOWN, 'Account not known', 'This module does not know the account yet: register it through Access, then retry shortly after')->response();
        }

        return Problem::of(new AccessDeniedHttpException())->response();
    }
}
