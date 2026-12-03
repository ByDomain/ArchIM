<?php

declare(strict_types=1);

namespace ArchIM\Party\Address;

enum AddressUseType: string
{
    case BILLING = 'BILLING';
    case MAILING = 'MAILING';
    case SHIPPING = 'SHIPPING';
    case RESIDENTIAL = 'RESIDENTIAL';
    case CONTACT = 'CONTACT';
}
