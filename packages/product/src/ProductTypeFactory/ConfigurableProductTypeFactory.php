<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\ProductTypeFactory;

use ByDomain\ArchIM\Product\Applicability\ApplicabilityConstraint;
use ByDomain\ArchIM\Product\Feature\Constraint\Unconstrained;
use ByDomain\ArchIM\Product\Feature\FeatureValueType;
use ByDomain\ArchIM\Product\Feature\ProductFeatureType;
use ByDomain\ArchIM\Product\Feature\ProductFeatureTypeDefinition;
use ByDomain\ArchIM\Product\ProductBuilder;
use ByDomain\ArchIM\Product\ProductDescription;
use ByDomain\ArchIM\Product\ProductMetadata;
use ByDomain\ArchIM\Product\ProductName;
use ByDomain\ArchIM\Product\ProductTrackingStrategy;
use ByDomain\ArchIM\Product\ProductType;
use ByDomain\ArchIM\Product\TextualProductIdentifier;
use ByDomain\ArchIM\Quantity\Unit;

readonly class ConfigurableProductTypeFactory
{
    public function __construct(
        private ApplicabilityConstraintFactory $applicabilityConstraintFactory,
        private FeatureValueConstraintFactory $featureValueConstraintFactory,
    ) {}

    public function create(array $config): ProductType
    {
        $id = TextualProductIdentifier::of($config['id']);
        $name = ProductName::of($config['id']);

        $applicabilityConstraint = isset($config['applicabilityConstraint']) ? $this->applicabilityConstraintFactory->create($config['applicabilityConstraint']) : ApplicabilityConstraint::alwaysTrue();

        $builder = new ProductBuilder(
            id: $id,
            name: $name,
            description: ProductDescription::empty(),
        )
            ->withApplicabilityConstraint($applicabilityConstraint)
            ->asProductType(
                preferredUnit: Unit::pieces(),
                trackingStrategy: ProductTrackingStrategy::INDIVIDUALLY_TRACKED,
            )
        ;

        foreach ($config['features'] as $feature) {
            $featureValueType = FeatureValueType::from($feature['type'] ?? FeatureValueType::TEXT->value);
            $featureConstraint = isset($feature['constraint']) ? $this->featureValueConstraintFactory->create($feature['constraint']) : new Unconstrained($featureValueType);

            $featureType = ProductFeatureType::of($feature['name'], $featureConstraint);
            $featureDefinition = ProductFeatureTypeDefinition::optional($featureType);
            if ($feature['mandatory'] ?? false) {
                $featureDefinition = ProductFeatureTypeDefinition::mandatory($featureType);
            }

            $builder->withFeature($featureDefinition);
        }

        $builder->withMetadata(ProductMetadata::of($config['metadata'] ?? []));

        return $builder->build();
    }
}
