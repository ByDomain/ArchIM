<?php

declare(strict_types=1);

namespace ArchIM\Party\Address;

interface AddressDetails extends \Stringable
{
    public function equals(AddressDetails $other): bool;
}
