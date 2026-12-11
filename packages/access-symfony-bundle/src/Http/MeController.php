<?php

declare(strict_types=1);

namespace ArchIM\AccessSymfonyBundle\Http;

use ArchIM\Access\PublishedLanguage\AccountGateway;
use ArchIM\Access\PublishedLanguage\AccountId;
use ArchIM\Access\PublishedLanguage\Command\RegisterOnSignIn;
use ArchIM\Access\PublishedLanguage\Issuer;
use ArchIM\Access\PublishedLanguage\Subject;
use ArchIM\Access\ReadModel\AccessQueriesGateway;
use ArchIM\Access\ReadModel\AccountRecord;
use ArchIM\Access\ReadModel\GrantRecord;
use ArchIM\Access\TrustedIssuers;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Core\User\OidcUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * `GET /access/v1/me`: the account of the caller, the subject of the issuer that signed its access token, registered
 * just in time when Access does not know it yet (ADR 0017). The token is validated by the application's firewall with
 * the `oidc` token handler; Access trusts the issuers its configuration names, and registers nobody without a token.
 */
final readonly class MeController
{
    public function __construct(
        private AccountGateway $accounts,
        private AccessQueriesGateway $queries,
        private TrustedIssuers $trustedIssuers,
        private EcotoneClockInterface $clock,
    ) {}

    public function me(#[CurrentUser] ?UserInterface $caller): JsonResponse
    {
        if (!$caller instanceof OidcUser) {
            throw new BearerTokenRequired();
        }
        [$issuer, $subject] = self::identity($caller);
        if (!$this->trustedIssuers->trusts($issuer)) {
            throw new AccessDeniedHttpException(\sprintf('Issuer %s is not trusted', $issuer));
        }
        $signedInAt = \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone('UTC'));
        ConcurrentChange::retried(fn() => $this->accounts->registerOnSignIn(new RegisterOnSignIn($issuer, $subject, $signedInAt)));
        $id = AccountId::of($issuer, $subject);

        return new JsonResponse(self::json($this->queries->account($id) ?? throw new \LogicException(\sprintf('Account %s was registered but cannot be read', $id))));
    }

    /** @return array{Issuer, Subject} */
    private static function identity(OidcUser $caller): array
    {
        $issuer = $caller->getAdditionalClaims()['iss'] ?? null;
        $subject = $caller->getSub();
        if (!\is_string($issuer) || $issuer === '' || $subject === null || $subject === '') {
            throw new BearerTokenRequired('The access token names no issuer or no subject');
        }

        return [Issuer::of($issuer), Subject::of($subject)];
    }

    /** @return array<string, mixed> */
    private static function json(AccountRecord $account): array
    {
        return [
            'accountId' => $account->accountId,
            'kind' => $account->kind,
            'issuer' => $account->issuer,
            'subject' => $account->subject,
            'status' => $account->status,
            'partyId' => $account->partyId,
            'registeredAt' => HttpApi::moment($account->registeredAt),
            'grants' => array_map(static fn(GrantRecord $grant): array => [
                'role' => $grant->role,
                'resource' => $grant->resourceKind === null ? null : ['kind' => $grant->resourceKind, 'id' => $grant->resourceId],
                'grantedAt' => HttpApi::moment($grant->grantedAt),
            ], $account->grants),
        ];
    }
}
