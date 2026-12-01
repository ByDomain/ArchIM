<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Consent;

use ByDomain\ArchIM\Crm\Vocabulary;

/** Where a consent was given or recorded (`web-form`, `call-recording`, `signed-document`, …): CRM's vocabulary. */
final readonly class SourceKind implements \Stringable
{
    private function __construct(public string $name) {}

    public static function of(string $name): self
    {
        Vocabulary::assertWord($name, 'kind of source');

        return new self($name);
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
