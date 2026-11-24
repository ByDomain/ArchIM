<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Modelling\Attribute;

use Ecotone\Modelling\Attribute\Version;

trait WithProtectedAggregateVersioning
{
    #[Version]
    protected int $version = 0;
}
