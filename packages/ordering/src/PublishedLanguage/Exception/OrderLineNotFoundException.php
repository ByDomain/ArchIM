<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Exception;

use ByDomain\ArchIM\Ordering\PublishedLanguage\OrderLineId;

class OrderLineNotFoundException extends OrderingException
{
    public static function for(OrderLineId $lineId): self
    {
        return new self(message: 'Order line not found: ' . $lineId);
    }
}
