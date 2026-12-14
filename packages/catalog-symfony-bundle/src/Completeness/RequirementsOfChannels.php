<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Completeness;

use ArchIM\Catalog\Completeness\ChannelRequirements;
use ArchIM\Catalog\Completeness\ConfiguredCompletenessRules;
use ArchIM\Catalog\Entry\Locale;

/** The requirements of completeness written in the bundle's configuration (`archim_catalog.completeness`). */
final class RequirementsOfChannels
{
    /** @param array<string, array{locales: list<string>, metadata_keys: list<string>, in_category: bool, party_roles: list<string>}> $byChannel */
    public static function rules(array $byChannel): ConfiguredCompletenessRules
    {
        return new ConfiguredCompletenessRules(array_map(static fn(array $requirements): ChannelRequirements => new ChannelRequirements(
            array_map(Locale::of(...), $requirements['locales']),
            $requirements['metadata_keys'],
            $requirements['in_category'],
            $requirements['party_roles'],
        ), $byChannel));
    }
}
