<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\Completeness;

use ByDomain\ArchIM\Catalog\Entry\Channel;

/** The customer's requirements per channel; the runtime configures them (`ConfiguredCompletenessRules`). */
interface CompletenessRules
{
    public function requirementsOf(Channel $channel): ChannelRequirements;
}
