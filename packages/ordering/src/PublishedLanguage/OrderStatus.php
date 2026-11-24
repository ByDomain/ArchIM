<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

enum OrderStatus: string
{
    case DRAFT = 'draft';
    case CONFIRMED = 'confirmed';
    case PENDING_ALLOCATION = 'pending_allocation';
    case PROCESSING = 'processing';
    case FULFILLED = 'fulfilled';
    case CLOSED = 'closed';
    case CANCELLED = 'cancelled';

    public function canAddLines(): bool
    {
        return $this === self::DRAFT;
    }

    public function canModifyLines(): bool
    {
        return $this === self::DRAFT || $this === self::CONFIRMED;
    }

    public function canCancel(): bool
    {
        return $this !== self::CLOSED && $this !== self::CANCELLED;
    }

    public function isFinal(): bool
    {
        return $this === self::FULFILLED || $this === self::CANCELLED;
    }
}
