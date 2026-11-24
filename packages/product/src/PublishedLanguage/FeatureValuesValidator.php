<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\PublishedLanguage;

use ByDomain\ArchIM\Product\Feature\FeatureValueType;
use ByDomain\ArchIM\Product\Feature\ProductFeatureTypes;

final readonly class FeatureValuesValidator
{
    /**
     * @param array<string, mixed> $values
     */
    public function validate(ProductFeatureTypes $featureTypes, array $values): ValidatedFeatureValues
    {
        $issues = [];
        $attributes = [];

        foreach ($values as $field => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $feature = $featureTypes->getFeatureType((string) $field);
            if ($feature === null) {
                continue;
            }

            $elements = is_array($value) ? $value : [$value];
            $canonicalStrings = [];
            $fieldHasIssue = false;

            foreach ($elements as $element) {
                $casted = self::coerce($feature->constraint()->valueType(), $element);
                if ($casted === null || !$feature->isValidValue($casted)) {
                    $issues[] = new FeatureValueIssue(
                        (string) $field,
                        is_scalar($element) ? (string) $element : json_encode($element, JSON_THROW_ON_ERROR),
                        $feature->constraint()->desc(),
                    );
                    $fieldHasIssue = true;

                    continue;
                }
                $canonicalStrings[] = $feature->constraint()->valueType()->castTo($casted);
            }

            if (!$fieldHasIssue && $canonicalStrings !== []) {
                $attributes[(string) $field] = is_array($value)
                    ? json_encode($canonicalStrings, JSON_THROW_ON_ERROR)
                    : $canonicalStrings[0];
            }
        }

        return new ValidatedFeatureValues($issues, $attributes);
    }

    private static function coerce(FeatureValueType $type, mixed $value): mixed
    {
        if ($type->isInstance($value)) {
            return $value;
        }

        if ($type === FeatureValueType::DATE && is_string($value)) {
            try {
                return new \DateTimeImmutable($value);
            } catch (\Throwable) {
                return null;
            }
        }

        return $value;
    }
}
