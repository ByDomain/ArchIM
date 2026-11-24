<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Address;

enum AddressUseType: string
{
    case BILLING = 'BILLING';
    case MAILING = 'MAILING';
    case SHIPPING = 'SHIPPING';
    case RESIDENTIAL = 'RESIDENTIAL';
    case CONTACT = 'CONTACT';
}
