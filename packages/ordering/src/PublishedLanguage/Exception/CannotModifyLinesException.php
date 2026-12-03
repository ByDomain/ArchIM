<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage\Exception;

use ArchIM\Ordering\PublishedLanguage\OrderStatus;

class CannotModifyLinesException extends OrderingException
{
    public static function inStatus(OrderStatus $status): self
    {
        return new self(message: 'Cannot modify lines in status: ' . $status->name);
    }
}
