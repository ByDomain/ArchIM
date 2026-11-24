<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Modelling\Attribute;

use Ecotone\Modelling\Attribute\AggregateEvents;

trait WithProtectedEvents
{
    protected ?array $recordedEvents = null;

    public function recordThat(object $event): void
    {
        if (!$this->recordedEvents) {
            $this->recordedEvents = [];
        }

        $this->recordedEvents[] = $event;
    }

    #[AggregateEvents]
    public function getRecordedEvents(): array
    {
        if (!$this->recordedEvents) {
            return [];
        }

        $recordedEvents = $this->recordedEvents;
        $this->recordedEvents = null;

        return $recordedEvents;
    }
}
