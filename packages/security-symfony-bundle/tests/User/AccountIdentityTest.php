<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\User;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class AccountIdentityTest extends TestCase
{
    /** The account Access derives for the same issuer and subject (Access's own tests hold the same id). */
    #[Test]
    public function an_account_is_the_one_access_derives(): void
    {
        self::assertSame('a0a90ad3-9303-538c-8dbd-dfb7a1a37be8', AccountIdentity::of('https://id.example.com', 'anna'));
        self::assertNotSame(AccountIdentity::of('https://id.example.com', 'anna'), AccountIdentity::of('https://id.example.org', 'anna'));
    }
}
