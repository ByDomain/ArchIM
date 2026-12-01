<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\PublishedLanguage\PublicEvent;

use ByDomain\ArchIM\Messaging\FactOfAggregate;
use ByDomain\ArchIM\Messaging\PublicEvent;

/** The interaction `id` about `about` was recorded by mistake and leaves the timelines. Final. */
final readonly class InteractionRetracted implements PublicEvent
{
    use FactOfAggregate;

    public const string PUBLIC_NAME = 'public.crm.interaction_retracted';

    public function __construct(
        public string $id,
        public int $version,
        public string $about,
    ) {}

    public static function publicName(): string
    {
        return self::PUBLIC_NAME;
    }
}
