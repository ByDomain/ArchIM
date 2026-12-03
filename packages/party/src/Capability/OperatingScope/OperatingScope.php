<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability\OperatingScope;

interface OperatingScope
{
    public function scopeType(): string;

    public function satisfies(OperatingScope $requirement): bool;

    public function equals(OperatingScope $other): bool;
}
