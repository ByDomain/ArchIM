<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\User;

use Ramsey\Uuid\Uuid;

/**
 * The account an issuer and a subject sign in with, as Access derives it (`access.definitions.json#/$defs/accountId`):
 * a name-based UUID (version 5) of `<issuer>\n<subject>` in Access's namespace, so no lookup is needed to find it.
 */
final class AccountIdentity
{
    /** Access's namespace of accounts; it never changes. */
    public const string ACCOUNT_NAMESPACE = '5d0b6c2e-8f3a-4b1e-9a7d-2c4e6f8a0b13';

    public static function of(string $issuer, string $subject): string
    {
        return Uuid::uuid5(self::ACCOUNT_NAMESPACE, $issuer . "\n" . $subject)->toString();
    }
}
