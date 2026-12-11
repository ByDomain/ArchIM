<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\Voter;

use ArchIM\SecuritySymfonyBundle\User\Caller;
use ArchIM\SecuritySymfonyBundle\User\HeldPermission;
use ArchIM\SecuritySymfonyBundle\User\SecuredResource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

final class PermissionVoterTest extends TestCase
{
    #[Test]
    public function it_grants_what_the_caller_holds_and_denies_the_rest(): void
    {
        $token = self::token(true, new HeldPermission('demo.view'), new HeldPermission('demo.change', 'item', '7'));

        self::assertSame(VoterInterface::ACCESS_GRANTED, self::vote($token, 'demo.view'));
        self::assertSame(VoterInterface::ACCESS_GRANTED, self::vote($token, 'demo.change', new SecuredResource('item', '7')));
        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote($token, 'demo.change', new SecuredResource('item', '8')));
        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote($token, 'demo.change'));
        self::assertSame(['The caller does not hold demo.change'], self::reasons($token, 'demo.change'));
        self::assertSame([], self::reasons($token, 'demo.view'));
    }

    #[Test]
    public function it_denies_an_account_not_active_and_a_user_that_is_no_account(): void
    {
        self::assertSame(['The caller\'s account is not active'], self::reasons(self::token(false, new HeldPermission('demo.view')), 'demo.view'));
        self::assertSame(['The caller is no account'], self::reasons(new UsernamePasswordToken(new InMemoryUser('anna', null), 'api'), 'demo.view'));
        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(new UsernamePasswordToken(new InMemoryUser('anna', null), 'api'), 'demo.view'));
        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(new NullToken(), 'demo.view'));
        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote(self::token(false, new HeldPermission('demo.view')), 'demo.view'), 'without a vote to explain');
    }

    /** Symfony's own attributes (`IS_AUTHENTICATED`, `ROLE_…`) are not its to decide. */
    #[Test]
    public function it_abstains_from_what_is_no_permission_of_a_module(): void
    {
        $token = self::token(true, new HeldPermission('demo.view'));

        foreach (['IS_AUTHENTICATED', 'ROLE_ADMIN', 'demo', 'demo.', 'Demo.view', 'demo.view.more'] as $attribute) {
            self::assertSame(VoterInterface::ACCESS_ABSTAIN, self::vote($token, $attribute), $attribute);
        }
    }

    /** A module's voter deciding on its own object never decides a permission alone: the permission is denied. */
    #[Test]
    public function it_denies_a_permission_on_a_subject_that_is_no_resource(): void
    {
        $token = self::token(true, new HeldPermission('demo.view'));

        self::assertSame(VoterInterface::ACCESS_DENIED, self::vote($token, 'demo.view', new \stdClass()));
        $vote = new Vote();
        new PermissionVoter()->vote($token, new \stdClass(), ['demo.view'], $vote);
        self::assertSame(['A permission is held everywhere or on a ArchIM\SecuritySymfonyBundle\User\SecuredResource, not on stdClass'], $vote->reasons);
    }

    private static function vote(TokenInterface $token, string $attribute, mixed $subject = null): int
    {
        return new PermissionVoter()->vote($token, $subject, [$attribute]);
    }

    /** @return list<string> */
    private static function reasons(TokenInterface $token, string $attribute): array
    {
        $vote = new Vote();
        new PermissionVoter()->vote($token, null, [$attribute], $vote);

        return $vote->reasons;
    }

    private static function token(bool $active, HeldPermission ...$permissions): TokenInterface
    {
        return new UsernamePasswordToken(new Caller('a0a90ad3-9303-538c-8dbd-dfb7a1a37be8', 'https://id.example.com', 'anna', true, $active, null, array_values($permissions)), 'api');
    }
}
