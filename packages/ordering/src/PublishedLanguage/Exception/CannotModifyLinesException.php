<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Exception;

use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderStatus;

class CannotModifyLinesException extends OrderingException
{
    public static function inStatus(OrderStatus $status): self
    {
        return new self(message: 'Cannot modify lines in status: ' . $status->name);
    }
}
