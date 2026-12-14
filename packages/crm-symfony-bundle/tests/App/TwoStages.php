<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\App;

use ArchIM\Crm\Opportunity\Pipeline;
use ArchIM\Crm\Opportunity\PipelineStage;
use ArchIM\Crm\Opportunity\StageName;

/** An application's own pipeline, implementing CRM's port. */
final class TwoStages implements Pipeline
{
    public function stage(StageName $name): ?PipelineStage
    {
        return \in_array((string) $name, ['talks', 'offer'], true) ? new PipelineStage($name, 50) : null;
    }
}
