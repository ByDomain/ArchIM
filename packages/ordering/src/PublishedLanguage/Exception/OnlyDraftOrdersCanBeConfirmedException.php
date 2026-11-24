<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage\Exception;

class OnlyDraftOrdersCanBeConfirmedException extends OrderingException
{
    public function __construct()
    {
        parent::__construct(message: 'Only DRAFT orders can be confirmed');
    }
}
