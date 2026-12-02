<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\ReadModel;

use ByDomain\ArchIM\Crm\Lead\LeadStatus;

/** Leads, all of them or those in one status. */
final readonly class FindLeads
{
    public function __construct(public ?LeadStatus $status = null) {}
}
