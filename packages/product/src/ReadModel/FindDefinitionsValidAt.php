<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ReadModel;

use Assert\Assertion;
use ByDomain\ArchIM\Product\ProductKind;

/**
 * Definitions with a version valid at `at` (now when null), of `kind` when given, whose name in that version contains
 * `name` (case-insensitive) when given; ordered by name.
 */
final readonly class FindDefinitionsValidAt
{
    public function __construct(
        public ?\DateTimeImmutable $at = null,
        public ?ProductKind $kind = null,
        public ?string $name = null,
        public int $limit = 100,
    ) {
        Assertion::range($limit, 1, 500, 'Limit must be between 1 and 500');
    }
}
