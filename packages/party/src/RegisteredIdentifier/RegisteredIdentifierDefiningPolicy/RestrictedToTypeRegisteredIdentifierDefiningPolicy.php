<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierDefiningPolicy;

use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;

final readonly class RestrictedToTypeRegisteredIdentifierDefiningPolicy implements RegisteredIdentifierDefiningPolicy
{
    /** @param RegisteredIdentifierByTypeRestriction[] $typeRestrictions */
    public function __construct(private array $typeRestrictions) {}

    /**
     * @param array<RegisteredIdentifier> $existingIdentifiers
     */
    public function isIdentifierDefinitionAllowedFor(array $existingIdentifiers, RegisteredIdentifier $identifier): bool
    {
        $typeRestriction = array_find($this->typeRestrictions, static fn(RegisteredIdentifierByTypeRestriction $restriction): bool => $identifier->isOfType($restriction->type));
        if (!$typeRestriction) {
            return false;
        }

        $existingIdentifiersByType = count(array_filter($existingIdentifiers, static fn(RegisteredIdentifier $identifier): bool => $identifier->isOfType($typeRestriction->type)));

        return $existingIdentifiersByType < $typeRestriction->max;
    }
}
