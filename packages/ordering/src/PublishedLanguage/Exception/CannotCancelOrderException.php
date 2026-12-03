<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage\Exception;

use ArchIM\Ordering\PublishedLanguage\OrderStatus;

class CannotCancelOrderException extends OrderingException
{
    public static function inStatus(OrderStatus $status): self
    {
        return new self('Cannot cancel order in status: ' . $status->name);
    }
}
