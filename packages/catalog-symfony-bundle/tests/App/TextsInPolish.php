<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\App;

use ArchIM\Catalog\Completeness\ChannelRequirements;
use ArchIM\Catalog\Completeness\CompletenessRules;
use ArchIM\Catalog\Entry\Channel;
use ArchIM\Catalog\Entry\Locale;

/** An application's own requirements of completeness: every channel needs a text in Polish. */
final class TextsInPolish implements CompletenessRules
{
    public function requirementsOf(Channel $channel): ChannelRequirements
    {
        return new ChannelRequirements([Locale::of('pl-PL')]);
    }
}
