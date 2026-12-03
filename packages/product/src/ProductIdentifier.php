<?php

declare(strict_types=1);

namespace ArchIM\Product;

interface ProductIdentifier extends \Stringable
{
    public function __toString(): string;

    public function type(): string;
}
