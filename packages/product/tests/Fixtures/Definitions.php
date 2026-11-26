<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Fixtures;

use ByDomain\ArchIM\Product\Applicability\ApplicabilityConstraint;
use ByDomain\ArchIM\Product\Feature\FeatureValueType;
use ByDomain\ArchIM\Product\Feature\ProductFeatureType;
use ByDomain\ArchIM\Product\Package\SelectionRule;
use ByDomain\ArchIM\Product\PackageType;
use ByDomain\ArchIM\Product\ProductBuilder;
use ByDomain\ArchIM\Product\ProductDescription;
use ByDomain\ArchIM\Product\ProductIdentifier;
use ByDomain\ArchIM\Product\ProductName;
use ByDomain\ArchIM\Product\ProductTrackingStrategy;
use ByDomain\ArchIM\Product\ProductType;
use ByDomain\ArchIM\Product\TextualProductIdentifier;
use ByDomain\ArchIM\Product\UuidProductIdentifier;
use ByDomain\ArchIM\Quantity\Unit;

/** Definitions using every kind of feature constraint, applicability constraint and selection rule. */
final class Definitions
{
    public static function pen(?ProductIdentifier $id = null, string $name = 'Pen P-100'): ProductType
    {
        return new ProductBuilder($id ?? TextualProductIdentifier::of('pen-' . bin2hex(random_bytes(4))), ProductName::of($name), ProductDescription::of('A ballpoint pen'))
            ->withMetadata('category', 'writing-instruments')
            ->withApplicabilityConstraint(ApplicabilityConstraint::and(
                ApplicabilityConstraint::in('channel', 'web', 'shop'),
                ApplicabilityConstraint::not(ApplicabilityConstraint::equalsTo('region', 'XX')),
                ApplicabilityConstraint::or(ApplicabilityConstraint::greaterThan('age', 6), ApplicabilityConstraint::lessThan('age', 3), ApplicabilityConstraint::between('age', 3, 6)),
            ))
            ->asProductType(Unit::pieces(), ProductTrackingStrategy::BATCH_TRACKED)
            ->withMandatoryFeature(ProductFeatureType::withAllowedValues('colour', 'blue', 'black'))
            ->withOptionalFeature(ProductFeatureType::withNumericRange('length', 100, 160))
            ->withOptionalFeature(ProductFeatureType::withDecimalRange('tip', '0.5', '1.0'))
            ->withOptionalFeature(ProductFeatureType::withRegex('code', '^P-[0-9]{3}$'))
            ->withOptionalFeature(ProductFeatureType::withDateRange('launch', '2026-01-01', '2026-12-31'))
            ->withOptionalFeature(ProductFeatureType::unconstrained('engraving', FeatureValueType::TEXT))
            ->build();
    }

    public static function laptopBundle(?ProductIdentifier $id = null): PackageType
    {
        $laptop = UuidProductIdentifier::random();
        $bag = TextualProductIdentifier::of('bag-black');

        $builder = new ProductBuilder($id ?? UuidProductIdentifier::random(), ProductName::of('Laptop bundle'), ProductDescription::of('A laptop with a bag'))
            ->withMetadata('season', 'autumn')
            ->asPackageType()
            ->withSingleChoice('laptops', $laptop)
            ->withOptionalChoice('bags', $bag, TextualProductIdentifier::of('bag-grey'))
            ->withProductSet('antivirus', TextualProductIdentifier::of('av-1'));
        $antivirus = $builder->getProductSet('antivirus');
        $bags = $builder->getProductSet('bags');
        \assert($antivirus !== null && $bags !== null);

        return $builder
            ->withRule(SelectionRule::ifThen(SelectionRule::single($bags), SelectionRule::or(SelectionRule::optional($antivirus), SelectionRule::not(SelectionRule::required($antivirus)))))
            ->withRule(SelectionRule::and(SelectionRule::isSubsetOf($antivirus, 0, 2)))
            ->build();
    }
}
