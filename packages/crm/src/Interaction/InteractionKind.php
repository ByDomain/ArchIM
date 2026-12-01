<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Interaction;

use Assert\Assertion;

/** What happened (`call`, `meeting`, `email`, `note`, `visit`, …): CRM's own vocabulary, configured per customer. */
final readonly class InteractionKind implements \Stringable
{
    private function __construct(public string $name) {}

    public static function of(string $name): self
    {
        Assertion::maxLength($name, 64, 'A kind of interaction has at most 64 characters');
        Assertion::regex($name, '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', \sprintf('"%s" is not a kind of interaction: lowercase words joined by hyphens', $name));

        return new self($name);
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
