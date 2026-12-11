<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\User;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The caller of a module's API: the account its token signs in with, as the kernel's projection of Access's public
 * events knows it, the party it acts for and the permissions it holds. An account the projection does not know yet
 * (its registration not projected, even if a later event of it was), or not activated, or suspended, holds nothing: it is authenticated by its token and refused everything (`403`; the
 * first with `account-not-known`, `ApiFirewall`).
 */
final readonly class Caller implements UserInterface
{
    /** @param list<HeldPermission> $permissions */
    public function __construct(
        public string $accountId,
        public string $issuer,
        public string $subject,
        public bool $known,
        public bool $active,
        public ?string $party,
        public array $permissions,
    ) {}

    /** Whether it may do it everywhere, or, given a resource, everywhere or on that resource. */
    public function holds(string $permission, ?SecuredResource $resource = null): bool
    {
        if (!$this->active) {
            return false;
        }

        return array_any($this->permissions, static fn(HeldPermission $held): bool => $held->permission === $permission
            && ($held->everywhere() || ($resource !== null && $held->resourceKind === $resource->kind && $held->resourceId === $resource->id)));
    }

    public function getUserIdentifier(): string
    {
        return $this->accountId;
    }

    /** No Symfony roles: what a caller may do is decided by its permissions (`PermissionVoter`). */
    public function getRoles(): array
    {
        return [];
    }

    public function eraseCredentials(): void {}
}
