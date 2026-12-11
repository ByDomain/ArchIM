<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\User;

/** A permission the caller holds through a grant: everywhere, or on one resource of a kind. */
final readonly class HeldPermission
{
    public function __construct(
        public string $permission,
        public ?string $resourceKind = null,
        public ?string $resourceId = null,
    ) {}

    public function everywhere(): bool
    {
        return $this->resourceKind === null;
    }
}
