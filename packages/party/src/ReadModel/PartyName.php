<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\ReadModel;

/** A name the party is known under: the full name of a person (`use` = `person`) or an organization name by its use. */
final readonly class PartyName
{
    public const string PERSON_USE = 'person';

    public function __construct(
        public string $name,
        public string $use,
        public ?\DateTimeImmutable $validFrom = null,
        public ?\DateTimeImmutable $validTo = null,
    ) {}
}
