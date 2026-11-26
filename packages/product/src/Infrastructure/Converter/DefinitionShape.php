<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Infrastructure\Converter;

use ByDomain\ArchIM\Product\Feature\Constraint\AllowedValuesConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\DateRangeConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\DecimalRangeConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\FeatureValueConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\NumericRangeConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\RegexConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\Unconstrained;
use ByDomain\ArchIM\Product\Feature\ProductFeatureType;
use ByDomain\ArchIM\Product\Feature\ProductFeatureTypeDefinition;
use ByDomain\ArchIM\Product\Feature\ProductFeatureTypes;
use ByDomain\ArchIM\Product\Package\PackageStructure;
use ByDomain\ArchIM\Product\Package\ProductSet;
use ByDomain\ArchIM\Product\Package\SelectionRule;
use ByDomain\ArchIM\Product\PackageType;
use ByDomain\ArchIM\Product\Product;
use ByDomain\ArchIM\Product\ProductDescription;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\ProductKind;
use ByDomain\ArchIM\Product\ProductMetadata;
use ByDomain\ArchIM\Product\ProductName;
use ByDomain\ArchIM\Product\ProductTrackingStrategy;
use ByDomain\ArchIM\Product\ProductType;
use ByDomain\ArchIM\Product\ProductTypeFactory\ApplicabilityConstraintFactory;
use ByDomain\ArchIM\Product\ProductTypeFactory\FeatureValueConstraintFactory;
use ByDomain\ArchIM\Product\ProductTypeFactory\SelectionRuleFactory;
use ByDomain\ArchIM\Product\TextualProductIdentifier;
use ByDomain\ArchIM\Product\UuidProductIdentifier;
use ByDomain\ArchIM\Quantity\Unit;

/**
 * The shape of a product or package type definition, lossless both ways: stored in Product's private events and
 * published as the `definition` of a published version (`product.definitions.json`). Metadata is a list of key and value pairs.
 * Applicability and selection rules
 * use the configuration their factories read; an unbounded maximum of a selection rule is null.
 */
final class DefinitionShape
{
    /** @return array<string, mixed> */
    public static function of(Product $definition): array
    {
        $common = [
            'kind' => ProductKind::of($definition)->value,
            'id' => self::identifier($definition->id()),
            'name' => (string) $definition->name(),
            'description' => (string) $definition->description(),
            'metadata' => self::metadata($definition->metadata()),
            'applicability' => $definition->applicabilityConstraint()->toConfig(),
        ];

        return match (true) {
            $definition instanceof ProductType => [
                ...$common,
                'preferredUnit' => ['symbol' => $definition->preferredUnit()->symbol, 'name' => $definition->preferredUnit()->name],
                'trackingStrategy' => $definition->trackingStrategy()->value,
                'features' => array_map(self::feature(...), $definition->featureTypes()->definitions()),
            ],
            $definition instanceof PackageType => [
                ...$common,
                'trackingStrategy' => $definition->trackingStrategy()->value,
                'productSets' => array_values(array_map(
                    static fn(ProductSet $set): array => ['name' => $set->name(), 'products' => array_values(array_map(self::identifier(...), $set->products()))],
                    $definition->structure()->productSets(),
                )),
                'selectionRules' => array_map(static fn(SelectionRule $rule): array => $rule->toConfig(), $definition->structure()->selectionRules()),
            ],
            default => throw new \InvalidArgumentException('Unknown definition: ' . $definition::class),
        };
    }

    /** @param array<string, mixed> $shape */
    public static function toDefinition(array $shape): Product
    {
        $id = self::toIdentifier($shape['id']);
        $applicability = new ApplicabilityConstraintFactory()->create($shape['applicability']);
        $metadata = ProductMetadata::of(array_column($shape['metadata'], 'value', 'key'));

        return match (ProductKind::from($shape['kind'])) {
            ProductKind::PRODUCT_TYPE => new ProductType(
                $id,
                ProductName::of($shape['name']),
                ProductDescription::of($shape['description']),
                Unit::of($shape['preferredUnit']['symbol'], $shape['preferredUnit']['name']),
                ProductTrackingStrategy::from($shape['trackingStrategy']),
                new ProductFeatureTypes(array_map(self::toFeature(...), $shape['features'])),
                $metadata,
                $applicability,
            ),
            ProductKind::PACKAGE_TYPE => new PackageType(
                $id,
                ProductName::of($shape['name']),
                ProductDescription::of($shape['description']),
                ProductTrackingStrategy::from($shape['trackingStrategy']),
                $metadata,
                $applicability,
                self::toStructure($shape['productSets'], $shape['selectionRules']),
            ),
        };
    }

    /** @return array{type: string, value: string} */
    public static function identifier(ProductIdentifier $identifier): array
    {
        return ['type' => $identifier->type(), 'value' => (string) $identifier];
    }

    /** @param array{type: string, value: string} $identifier */
    public static function toIdentifier(array $identifier): ProductIdentifier
    {
        return match ($identifier['type']) {
            UuidProductIdentifier::TYPE => UuidProductIdentifier::of($identifier['value']),
            TextualProductIdentifier::TYPE => TextualProductIdentifier::of($identifier['value']),
            default => throw new \InvalidArgumentException('Unknown product identifier type: ' . $identifier['type']),
        };
    }

    /** @return list<array{key: string, value: string}> metadata as a list, so that none is still a JSON array */
    private static function metadata(ProductMetadata $metadata): array
    {
        $entries = [];
        foreach ($metadata->toArray() as $key => $value) {
            $entries[] = ['key' => (string) $key, 'value' => (string) $value];
        }

        return $entries;
    }

    /** @return array<string, mixed> */
    private static function feature(ProductFeatureTypeDefinition $definition): array
    {
        return [
            'name' => $definition->featureType()->name(),
            'mandatory' => $definition->isMandatory(),
            'constraint' => self::constraint($definition->featureType()->constraint()),
        ];
    }

    /** @param array<string, mixed> $feature */
    private static function toFeature(array $feature): ProductFeatureTypeDefinition
    {
        $type = ProductFeatureType::of($feature['name'], new FeatureValueConstraintFactory()->create($feature['constraint']));

        return $feature['mandatory'] ? ProductFeatureTypeDefinition::mandatory($type) : ProductFeatureTypeDefinition::optional($type);
    }

    /** @return array<string, mixed> the configuration `FeatureValueConstraintFactory` reads */
    private static function constraint(FeatureValueConstraint $constraint): array
    {
        return match (true) {
            $constraint instanceof AllowedValuesConstraint => ['type' => $constraint->type(), 'allowedValues' => array_values($constraint->allowedValues())],
            $constraint instanceof DateRangeConstraint => ['type' => $constraint->type(), 'min' => $constraint->from()->format('Y-m-d'), 'max' => $constraint->to()->format('Y-m-d')],
            $constraint instanceof DecimalRangeConstraint => ['type' => $constraint->type(), 'min' => $constraint->min(), 'max' => $constraint->max()],
            $constraint instanceof NumericRangeConstraint => ['type' => $constraint->type(), 'min' => $constraint->min(), 'max' => $constraint->max()],
            $constraint instanceof RegexConstraint => ['type' => $constraint->type(), 'pattern' => $constraint->pattern()],
            $constraint instanceof Unconstrained => ['type' => $constraint->type(), 'valueType' => $constraint->valueType()->value],
            default => throw new \InvalidArgumentException('Unknown feature value constraint: ' . $constraint::class),
        };
    }

    /**
     * @param list<array{name: string, products: list<array{type: string, value: string}>}> $sets
     * @param list<array<string, mixed>>                                                  $rules
     */
    private static function toStructure(array $sets, array $rules): PackageStructure
    {
        $productSets = [];
        foreach ($sets as $set) {
            $productSets[$set['name']] = new ProductSet($set['name'], array_map(self::toIdentifier(...), $set['products']));
        }
        $factory = new SelectionRuleFactory();

        return new PackageStructure($productSets, array_map(static fn(array $rule): SelectionRule => $factory->create($rule, $productSets), $rules));
    }
}
