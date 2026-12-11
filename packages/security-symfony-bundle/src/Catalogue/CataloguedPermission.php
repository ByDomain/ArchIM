<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\Catalogue;

use Assert\Assertion;

/**
 * A permission of a module, as its catalogue gives it to Access (`access.replace_permission_catalogue`): its name
 * (`module.action`), what it allows, the shipped roles holding it unless a deployment changes them, and the kinds of
 * resource a grant of it can be scoped to.
 */
final readonly class CataloguedPermission
{
    public const array SHIPPED_ROLES = ['administrator', 'editor', 'viewer'];

    /**
     * @param list<string> $defaultRoles
     * @param list<string> $resourceKinds
     */
    public function __construct(
        public string $permission,
        public string $description,
        public array $defaultRoles = [],
        public array $resourceKinds = [],
    ) {
        Assertion::regex($permission, '/^[a-z][a-z0-9]*(-[a-z0-9]+)*\.[a-z][a-z0-9]*(_[a-z0-9]+)*$/D', \sprintf('A permission is named module.action: %s', $permission));
        Assertion::maxLength($permission, 128, \sprintf('A permission is named in at most 128 characters: %s', $permission));
        Assertion::regex($description, '/\S/', \sprintf('Permission %s says what it allows', $permission));
        Assertion::maxLength($description, 500, \sprintf('Permission %s says what it allows in at most 500 characters', $permission));
        Assertion::allInArray($defaultRoles, self::SHIPPED_ROLES, \sprintf('The default roles of %s are shipped roles: %s', $permission, implode(', ', self::SHIPPED_ROLES)));
        Assertion::true($defaultRoles === array_unique($defaultRoles), \sprintf('The default roles of %s are named once each', $permission));
        Assertion::allRegex($resourceKinds, '/^[a-z][a-z0-9]*(-[a-z0-9]+)*$/D', \sprintf('A kind of resource of %s is a word in lower case', $permission));
        Assertion::allMaxLength($resourceKinds, 64, \sprintf('A kind of resource of %s is named in at most 64 characters', $permission));
        Assertion::true($resourceKinds === array_unique($resourceKinds), \sprintf('The kinds of resource of %s are named once each', $permission));
    }

    public function module(): string
    {
        return strstr($this->permission, '.', true) ?: $this->permission;
    }
}
