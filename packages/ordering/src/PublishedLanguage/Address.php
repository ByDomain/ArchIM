<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

interface Address extends \Stringable
{
    public function type(): string;

    public function toArray(): array;
}
