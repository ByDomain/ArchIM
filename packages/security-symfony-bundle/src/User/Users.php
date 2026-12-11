<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\User;

use ArchIM\SecuritySymfonyBundle\Ecotone\AccessEvents;
use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\AttributesBasedUserProviderInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The user provider of a module's API firewall (ADR 0007, ADR 0017): the caller from the token's `iss` and `sub`, as
 * the kernel's projection of Access's public events knows its account, with no call to Access. The token proves only
 * who calls; `party_id` and roles claims are not read.
 *
 * @implements AttributesBasedUserProviderInterface<Caller>
 */
final readonly class Users implements AttributesBasedUserProviderInterface
{
    public function __construct(private Connection $connection) {}

    /** @param array<string, mixed> $attributes the token's claims */
    public function loadUserByIdentifier(string $identifier, array $attributes = []): UserInterface
    {
        $issuer = $attributes['iss'] ?? null;
        if (!\is_string($issuer) || $issuer === '') {
            throw new UserNotFoundException('The token names no issuer');
        }

        return $this->caller($issuer, $identifier);
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof Caller) {
            throw new UnsupportedUserException(\sprintf('%s gives callers only', self::class));
        }

        return $this->caller($user->issuer, $user->subject);
    }

    public function supportsClass(string $class): bool
    {
        return $class === Caller::class;
    }

    private function caller(string $issuer, string $subject): Caller
    {
        $accountId = AccountIdentity::of($issuer, $subject);
        $account = $this->connection->fetchAssociative('SELECT status, party_id FROM ' . AccessEvents::ACCOUNTS . ' WHERE account_id = ?', [$accountId]);
        $permissions = array_map(
            static fn(array $row): HeldPermission => new HeldPermission(
                (string) $row['permission'],
                $row['resource_kind'] === '' ? null : (string) $row['resource_kind'],
                $row['resource_kind'] === '' ? null : (string) $row['resource_id'],
            ),
            $this->connection->fetchAllAssociative(
                'SELECT DISTINCT held.permission, g.resource_kind, g.resource_id
                   FROM ' . AccessEvents::GRANTS . ' g
                   JOIN ' . AccessEvents::ROLES . ' r ON r.role = g.role
                   CROSS JOIN LATERAL jsonb_array_elements_text(r.permissions) AS held(permission)
                  WHERE g.account_id = ? AND g.held
                  ORDER BY held.permission, g.resource_kind, g.resource_id',
                [$accountId],
            ),
        );

        return new Caller(
            $accountId,
            $issuer,
            $subject,
            \is_string($account['status'] ?? null),
            ($account['status'] ?? null) === 'active',
            \is_string($account['party_id'] ?? null) ? $account['party_id'] : null,
            $permissions,
        );
    }
}
