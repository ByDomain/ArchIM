<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\SignIn;

use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * The people signed in, as the session keeps them: the demo has no users of its own to load, so a person is known only
 * from their sign-in, until their session ends.
 *
 * @implements UserProviderInterface<SignedInPerson>
 */
final class SignedInPeople implements UserProviderInterface
{
    public function refreshUser(UserInterface $user): SignedInPerson
    {
        if (!$user instanceof SignedInPerson) {
            throw new UnsupportedUserException(\sprintf('The demo signs in people, not %s', get_debug_type($user)));
        }

        return $user;
    }

    public function supportsClass(string $class): bool
    {
        return $class === SignedInPerson::class;
    }

    public function loadUserByIdentifier(string $identifier): SignedInPerson
    {
        throw new UserNotFoundException('A person is known from their sign-in only');
    }
}
