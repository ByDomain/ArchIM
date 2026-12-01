<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/**
 * The plan of the opportunity `id` with `party` revised: now expected to close on `expectedCloseOn` for `expectedValue`.
 */
final readonly class OpportunityPlanRevised implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.crm.opportunity_plan_revised';

    /** @param array{amount: string, currencyCode: string} $expectedValue */
    public function __construct(
        public string $id,
        public int $version,
        public string $party,
        public array $expectedValue,
        public string $expectedCloseOn,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
