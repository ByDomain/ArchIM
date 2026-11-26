<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\ReadModel;

use Assert\Assertion;

/**
 * Parties with a name valid at `validAt` (now when null) that contains `text`, case-insensitively: a person's full name,
 * any organization name (general or legal form).
 */
final readonly class SearchPartiesByName
{
    public function __construct(
        public string $text,
        public ?PartyKind $kind = null,
        public ?\DateTimeImmutable $validAt = null,
        public int $limit = 50,
    ) {
        Assertion::notBlank(trim($text), 'Search text cannot be blank');
        Assertion::between($limit, 1, 500, 'Limit must be between 1 and 500');
    }
}
