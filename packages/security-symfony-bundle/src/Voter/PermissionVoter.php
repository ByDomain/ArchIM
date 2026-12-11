<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\Voter;

use ArchIM\SecuritySymfonyBundle\User\Caller;
use ArchIM\SecuritySymfonyBundle\User\SecuredResource;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Decides every module's permission (`#[IsGranted('party.view')]`, `module.action`), whatever the subject, from what the
 * caller holds: everywhere, or, with a `SecuredResource` as the subject, everywhere or on that resource. Without a
 * resource only a grant everywhere counts; any other subject is denied, so that a permission is never left to a
 * module's own voter alone. A module's own voters add the rules that follow from its data; with the `unanimous`
 * strategy a denial is never outvoted.
 *
 * @extends Voter<string, mixed>
 */
final class PermissionVoter extends Voter
{
    private const string PERMISSION = '/^[a-z][a-z0-9]*(-[a-z0-9]+)*\.[a-z][a-z0-9]*(_[a-z0-9]+)*$/D';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return preg_match(self::PERMISSION, $attribute) === 1;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $caller = $token->getUser();
        if (!$caller instanceof Caller) {
            $vote?->addReason('The caller is no account');

            return false;
        }
        if (!$caller->active) {
            $vote?->addReason('The caller\'s account is not active');

            return false;
        }
        if ($subject !== null && !$subject instanceof SecuredResource) {
            $vote?->addReason(\sprintf('A permission is held everywhere or on a %s, not on %s', SecuredResource::class, get_debug_type($subject)));

            return false;
        }
        $held = $caller->holds($attribute, $subject);
        if (!$held) {
            $vote?->addReason(\sprintf('The caller does not hold %s', $attribute));
        }

        return $held;
    }
}
