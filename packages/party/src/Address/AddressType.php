<?php

declare(strict_types=1);

namespace ArchIM\Party\Address;

enum AddressType: string
{
    case EMAIL = 'EMAIL';
    case GEO = 'GEO';
    case GLN = 'GLN';
}
