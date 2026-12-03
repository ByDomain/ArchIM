<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage\Exception;

use ArchIM\Ordering\PublishedLanguage\OrderStatus;

class CannotAddLinesException extends OrderingException
{
    public static function inStatus(OrderStatus $status): self
    {
        return new self(message: 'Cannot add lines in status: ' . $status->name);
    }
}
