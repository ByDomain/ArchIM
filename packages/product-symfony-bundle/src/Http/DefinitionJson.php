<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Http;

use ArchIM\Product\Feature\Constraint\AllowedValuesConstraint;
use ArchIM\Product\Feature\Constraint\DateRangeConstraint;
use ArchIM\Product\Feature\Constraint\DecimalRangeConstraint;
use ArchIM\Product\Feature\Constraint\NumericRangeConstraint;
use ArchIM\Product\Feature\Constraint\RegexConstraint;
use ArchIM\Product\Feature\Constraint\Unconstrained;
use ArchIM\Product\Feature\FeatureValueType;
use ArchIM\Product\Infrastructure\Converter\DefinitionShape;
use ArchIM\Product\Product;
use ArchIM\Product\ProductIdentifier;
use ArchIM\Product\ProductKind;
use ArchIM\Product\ProductTrackingStrategy;
use ArchIM\Product\TextualProductIdentifier;
use ArchIM\Product\UuidProductIdentifier;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;

/**
 * A definition in Product's HTTP API: the shape Product stores and publishes it in (`DefinitionShape`,
 * `product.definitions.json`), so that a draft is sent and read as the same document a published version carries.
 * Every field is read before the model sees it: a missing field or one of the wrong type is a malformed request, a
 * value outside a closed list too; a value the model does not accept (a blank name, a decimal number that is none, a
 * range whose minimum is above its maximum) is answered as invalid by the model.
 */
final class DefinitionJson
{
    /** The definition the body carries. */
    public static function definition(JsonBody $body): Product
    {
        $kind = self::oneOf($body->string('kind'), 'kind', array_map(static fn(ProductKind $kind): string => $kind->value, ProductKind::cases()));
        $shape = [
            'kind' => $kind,
            'id' => self::identifier($body->object('id')),
            'name' => $body->string('name'),
            'description' => $body->string('description'),
            'metadata' => array_map(static fn(JsonBody $entry): array => ['key' => $entry->string('key'), 'value' => $entry->string('value')], $body->requiredObjects('metadata')),
            'applicability' => self::applicability($body->object('applicability')),
            'trackingStrategy' => self::oneOf($body->string('trackingStrategy'), 'trackingStrategy', array_map(static fn(ProductTrackingStrategy $strategy): string => $strategy->value, ProductTrackingStrategy::cases())),
        ];
        $shape += match (ProductKind::from($kind)) {
            ProductKind::PRODUCT_TYPE => [
                'preferredUnit' => ['symbol' => ($unit = $body->object('preferredUnit'))->string('symbol'), 'name' => $unit->string('name')],
                'features' => array_map(self::feature(...), $body->requiredObjects('features')),
            ],
            ProductKind::PACKAGE_TYPE => [
                'productSets' => array_map(
                    static fn(JsonBody $set): array => ['name' => $set->string('name'), 'products' => array_map(self::identifier(...), $set->requiredObjects('products'))],
                    $body->requiredObjects('productSets'),
                ),
                'selectionRules' => array_map(self::selectionRule(...), $body->requiredObjects('selectionRules')),
            ],
        };

        return DefinitionShape::toDefinition($shape);
    }

    /** @return array<string, mixed> the definition as the API answers it, in the shape it is sent in */
    public static function of(Product $definition): array
    {
        return DefinitionShape::of($definition);
    }

    /** A product identifier sent as Product publishes it, `{"type": "TEXT", "value": "pen-p100"}`. */
    public static function productIdentifier(JsonBody $identifier): ProductIdentifier
    {
        return DefinitionShape::toIdentifier(self::identifier($identifier));
    }

    /** @return array{type: string, value: string} */
    private static function identifier(JsonBody $identifier): array
    {
        return [
            'type' => self::oneOf($identifier->string('type'), 'type of a product identifier', [TextualProductIdentifier::TYPE, UuidProductIdentifier::TYPE]),
            'value' => $identifier->string('value'),
        ];
    }

    /** @return array<string, mixed> */
    private static function feature(JsonBody $feature): array
    {
        return ['name' => $feature->string('name'), 'mandatory' => $feature->bool('mandatory'), 'constraint' => self::constraint($feature->object('constraint'))];
    }

    /** @return array<string, mixed> the configuration `FeatureValueConstraintFactory` reads */
    private static function constraint(JsonBody $constraint): array
    {
        $type = self::oneOf($constraint->string('type'), 'type of a feature constraint', [
            AllowedValuesConstraint::TYPE, NumericRangeConstraint::TYPE, DecimalRangeConstraint::TYPE, RegexConstraint::TYPE, DateRangeConstraint::TYPE, Unconstrained::TYPE,
        ]);

        return ['type' => $type] + match ($type) {
            AllowedValuesConstraint::TYPE => ['allowedValues' => $constraint->requiredStrings('allowedValues')],
            NumericRangeConstraint::TYPE => ['min' => $constraint->int('min'), 'max' => $constraint->int('max')],
            DecimalRangeConstraint::TYPE => ['min' => $constraint->string('min'), 'max' => $constraint->string('max')],
            RegexConstraint::TYPE => ['pattern' => $constraint->string('pattern')],
            DateRangeConstraint::TYPE => ['min' => self::date($constraint, 'min'), 'max' => self::date($constraint, 'max')],
            Unconstrained::TYPE => ['valueType' => self::oneOf($constraint->string('valueType'), 'valueType', array_map(static fn(FeatureValueType $type): string => $type->value, FeatureValueType::cases()))],
        };
    }

    /** @return array<string, mixed> the configuration `ApplicabilityConstraintFactory` reads */
    private static function applicability(JsonBody $constraint): array
    {
        $type = self::oneOf($constraint->string('type'), 'type of an applicability constraint', ['alwaysTrue', 'equals', 'in', 'greaterThan', 'lessThan', 'between', 'not', 'and', 'or']);

        return ['type' => $type] + match ($type) {
            'alwaysTrue' => [],
            'equals' => ['parameter' => $constraint->string('parameter'), 'value' => $constraint->string('value')],
            'in' => ['parameter' => $constraint->string('parameter'), 'values' => $constraint->requiredStrings('values')],
            'greaterThan', 'lessThan' => ['parameter' => $constraint->string('parameter'), 'threshold' => $constraint->string('threshold')],
            'between' => ['parameter' => $constraint->string('parameter'), 'min' => $constraint->string('min'), 'max' => $constraint->string('max')],
            'not' => ['constraint' => self::applicability($constraint->object('constraint'))],
            'and', 'or' => ['constraints' => array_map(self::applicability(...), $constraint->requiredObjects('constraints'))],
        };
    }

    /** @return array<string, mixed> the configuration `SelectionRuleFactory` reads */
    private static function selectionRule(JsonBody $rule): array
    {
        $type = self::oneOf($rule->string('type'), 'type of a selection rule', ['isSubsetOf', 'and', 'or', 'not', 'ifThen']);

        return ['type' => $type] + match ($type) {
            'isSubsetOf' => ['set' => $rule->string('set'), 'min' => $rule->int('min'), 'max' => $rule->intOrNull('max')],
            'and', 'or' => ['rules' => array_map(self::selectionRule(...), $rule->requiredObjects('rules'))],
            'not' => ['rule' => self::selectionRule($rule->object('rule'))],
            'ifThen' => ['condition' => self::selectionRule($rule->object('condition')), 'then' => array_map(self::selectionRule(...), $rule->requiredObjects('then'))],
        };
    }

    /** A calendar date, `2026-12-01`. */
    private static function date(JsonBody $body, string $key): string
    {
        $value = $body->string($key);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new MalformedRequest(\sprintf('%s must be a date such as 2026-12-01, not %s', $key, $value));
        }

        return $value;
    }

    /**
     * @template T of string
     *
     * @param non-empty-list<T> $values
     *
     * @return T
     */
    private static function oneOf(string $value, string $name, array $values): string
    {
        if (!\in_array($value, $values, true)) {
            throw new MalformedRequest(\sprintf('Unknown %s %s; it is one of %s', $name, $value, implode(', ', $values)));
        }

        return $value;
    }
}
