<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

interface ProductIdentifier extends \Stringable
{
    public function __toString(): string;

    public function type(): string;
}
