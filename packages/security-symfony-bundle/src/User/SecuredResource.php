<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\User;

use Assert\Assertion;

/**
 * One resource of a module a permission may be held on, as a grant names it (`party` `4b9c…`): the subject of an
 * `#[IsGranted]` that a grant on that resource allows as well as a grant everywhere.
 */
final readonly class SecuredResource
{
    public function __construct(
        public string $kind,
        public string $id,
    ) {
        Assertion::regex($kind, '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/D', 'A kind of resource is a word in lower case');
        Assertion::notBlank($id, 'A resource has its id');
    }
}
