<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\ReadModel;

use Assert\Assertion;
use ByDomain\ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierType;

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
