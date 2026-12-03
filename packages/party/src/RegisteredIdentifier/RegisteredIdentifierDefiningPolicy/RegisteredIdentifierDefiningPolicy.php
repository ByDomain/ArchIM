<?php

declare(strict_types=1);

namespace ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierDefiningPolicy;

use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;

interface RegisteredIdentifierDefiningPolicy
{
    /**
     * @param RegisteredIdentifier[] $existingIdentifiers
     */
    public function isIdentifierDefinitionAllowedFor(array $existingIdentifiers, RegisteredIdentifier $identifier): bool;
}
