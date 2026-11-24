<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage;

final readonly class ValidatedFeatureValues
{
    /**
     * @param list<FeatureValueIssue> $issues
     * @param array<string, string>   $attributes feature-name → canonical spec value (JSON-encoded for multi-value)
     */
    public function __construct(
        public array $issues,
        public array $attributes,
    ) {}

    public function hasIssues(): bool
    {
        return $this->issues !== [];
    }
}
