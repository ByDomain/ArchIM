<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Product;

use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Uid\Uuid;

/**
 * What the form of a new product type asks, as Product's draft takes it (`PUT /product/v1/definitions/{productId}/draft`):
 * its name and description, how its items are tracked, its unit and up to FEATURES features, each mandatory or not,
 * taking the values listed (comma-separated) or any text when none is listed. It applies always and has no metadata.
 * The demo checks nothing Product checks: Product answers what is wrong, and the form shows it.
 *
 * The product's id, a UUID, is chosen when the form is shown and goes with it, so a form sent twice defines one draft:
 * Product answers the same draft again as it is.
 */
final readonly class ProductTypeForm
{
    public const int FEATURES = 3;

    public const array TRACKING_STRATEGIES = ['IDENTICAL', 'UNIQUE', 'INDIVIDUALLY_TRACKED', 'BATCH_TRACKED', 'INDIVIDUALLY_AND_BATCH_TRACKED'];

    /** @param list<array{name: string, mandatory: bool, values: string}> $features */
    public function __construct(
        public string $productId,
        public string $name = '',
        public string $description = '',
        public string $trackingStrategy = 'IDENTICAL',
        public string $unitSymbol = 'pcs',
        public string $unitName = 'pieces',
        public array $features = [],
    ) {}

    /** A form for a new product type, under a new id. */
    public static function new(): self
    {
        return new self(Uuid::v4()->toRfc4122());
    }

    /** @param InputBag<bool|float|int|string|null> $form */
    public static function submitted(InputBag $form): self
    {
        $features = [];
        foreach ($form->all('features') as $feature) {
            if (!\is_array($feature)) {
                continue;
            }
            $features[] = [
                'name' => trim(\is_string($feature['name'] ?? null) ? $feature['name'] : ''),
                'mandatory' => ($feature['mandatory'] ?? null) === '1',
                'values' => trim(\is_string($feature['values'] ?? null) ? $feature['values'] : ''),
            ];
        }

        return new self(
            productId: $form->getString('productId'),
            name: trim($form->getString('name')),
            description: trim($form->getString('description')),
            trackingStrategy: $form->getString('trackingStrategy'),
            unitSymbol: trim($form->getString('unitSymbol')),
            unitName: trim($form->getString('unitName')),
            features: \array_slice($features, 0, self::FEATURES),
        );
    }

    /** @return list<array{name: string, mandatory: bool, values: string}> the features, with empty rows to fill in */
    public function rows(): array
    {
        return [...$this->features, ...array_fill(0, max(0, self::FEATURES - \count($this->features)), ['name' => '', 'mandatory' => false, 'values' => ''])];
    }

    /** @return array<string, mixed> the body of the draft */
    public function draft(): array
    {
        $features = [];
        foreach ($this->features as $feature) {
            if ($feature['name'] === '') {
                continue;
            }
            $values = array_values(array_filter(array_map('trim', explode(',', $feature['values'])), static fn(string $value): bool => $value !== ''));
            $features[] = [
                'name' => $feature['name'],
                'mandatory' => $feature['mandatory'],
                'constraint' => $values === [] ? ['type' => 'UNCONSTRAINED', 'valueType' => 'TEXT'] : ['type' => 'ALLOWED_VALUES', 'allowedValues' => $values],
            ];
        }

        return [
            'kind' => 'PRODUCT_TYPE',
            'id' => ['type' => 'UUID', 'value' => $this->productId],
            'name' => $this->name,
            'description' => $this->description,
            'metadata' => [],
            'applicability' => ['type' => 'alwaysTrue'],
            'trackingStrategy' => $this->trackingStrategy,
            'preferredUnit' => ['symbol' => $this->unitSymbol, 'name' => $this->unitName],
            'features' => $features,
        ];
    }
}
