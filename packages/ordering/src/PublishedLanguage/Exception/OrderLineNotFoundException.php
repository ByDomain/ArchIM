<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage\Exception;

use ArchIM\Ordering\PublishedLanguage\OrderLineId;

class OrderLineNotFoundException extends OrderingException
{
    public static function for(OrderLineId $lineId): self
    {
        return new self(message: 'Order line not found: ' . $lineId);
    }
}
