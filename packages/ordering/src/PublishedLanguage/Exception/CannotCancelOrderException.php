<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Exception;

use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderStatus;

class CannotCancelOrderException extends OrderingException
{
    public static function inStatus(OrderStatus $status): self
    {
        return new self('Cannot cancel order in status: ' . $status->name);
    }
}
