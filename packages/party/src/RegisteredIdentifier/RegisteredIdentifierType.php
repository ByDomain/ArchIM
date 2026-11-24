<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\RegisteredIdentifier;

enum RegisteredIdentifierType: string
{
    case PASSPORT = 'PASSPORT';
    case PESEL = 'PESEL';
    case TEXT = 'TEXT';
    case VAT = 'VAT';
}
