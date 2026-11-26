<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\ReadModel;

final readonly class RegisteredIdentifierRecord
{
    public function __construct(
        public string $type,
        public string $value,
        public ?\DateTimeImmutable $validFrom = null,
        public ?\DateTimeImmutable $validTo = null,
    ) {}
}
