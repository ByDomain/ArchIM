<?php

declare(strict_types=1);

namespace ArchIM\Party\ReadModel;

use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierType;
use Assert\Assertion;

/**
 * Parties registered with the identifier `value` (exact match), of `type` when given, regardless of the identifier's
 * validity: an expired passport still identifies its holder.
 */
final readonly class FindPartiesByRegisteredIdentifier
{
    public function __construct(
        public string $value,
        public ?RegisteredIdentifierType $type = null,
    ) {
        Assertion::notBlank(trim($value), 'Registered identifier cannot be blank');
    }
}
