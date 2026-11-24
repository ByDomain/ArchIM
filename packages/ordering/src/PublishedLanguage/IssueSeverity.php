<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

enum IssueSeverity: string
{
    case NOTICE = 'notice';
    case WARNING = 'warning';
    case ERROR = 'error';
}
