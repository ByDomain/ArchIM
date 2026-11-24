<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage;

final readonly class FeatureValueIssue
{
    public function __construct(
        public string $field,
        public string $invalidValue,
        public string $expected,
    ) {}
}
