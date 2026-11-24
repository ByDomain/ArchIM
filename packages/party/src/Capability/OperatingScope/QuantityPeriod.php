<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability\OperatingScope;

enum QuantityPeriod: string
{
    case PER_DAY = 'PER_DAY';
    case PER_WEEK = 'PER_WEEK';
    case PER_MONTH = 'PER_MONTH';
    case PER_YEAR = 'PER_YEAR';
    case UNLIMITED = 'UNLIMITED';
}
