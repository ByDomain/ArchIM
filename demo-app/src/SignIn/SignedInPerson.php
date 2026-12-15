<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\SignIn;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The person signed in at the provider, as its user details tell them: the subject of their tokens and the name to
 * greet them by. What they may do is not here: the modules decide it from their account in Access.
 */
final readonly class SignedInPerson implements UserInterface
{
    /** @param non-empty-string $subject */
    public function __construct(
        public string $subject,
        public string $name,
    ) {}

    public function getUserIdentifier(): string
    {
        return $this->subject;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function eraseCredentials(): void {}
}
