<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

enum FulfillmentStatus: string
{
    case NOT_STARTED = 'not-started';
    case IN_PROGRESS = 'in-progress';
    case PARTIALLY_COMPLETED = 'partially-completed';
    case COMPLETED = 'completed';
    case FAILED = 'failed';
}
