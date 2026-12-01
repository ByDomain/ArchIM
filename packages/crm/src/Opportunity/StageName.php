<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Opportunity;

use ByDomain\ArchIM\Crm\Vocabulary;

/** An open stage of the pipeline (`qualification`, `proposal`, `negotiation`, …): CRM's vocabulary, configured per
 * customer in the `Pipeline`. */
final readonly class StageName implements \Stringable
{
    private function __construct(public string $name) {}

    public static function of(string $name): self
    {
        Vocabulary::assertWord($name, 'stage');

        return new self($name);
    }

    public function equals(self $other): bool
    {
        return $this->name === $other->name;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
