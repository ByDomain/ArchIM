<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Pipeline;

use ArchIM\Crm\Opportunity\ConfiguredPipeline;
use ArchIM\Crm\Opportunity\PipelineStage;
use ArchIM\Crm\Opportunity\StageName;

/** The pipeline written in the bundle's configuration (`archim_crm.pipeline`): its stages in order, each with its probability. */
final class StagesOfPipeline
{
    /** @param list<array{name: string, probability: int}> $stages */
    public static function pipeline(array $stages): ConfiguredPipeline
    {
        return new ConfiguredPipeline(array_map(static fn(array $stage): PipelineStage => new PipelineStage(StageName::of($stage['name']), $stage['probability']), $stages));
    }
}
