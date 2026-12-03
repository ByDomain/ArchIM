<?php

declare(strict_types=1);

namespace ArchIM\Product\ProductTypeFactory;

use ArchIM\Product\Applicability\ApplicabilityConstraint;
use ArchIM\Product\Feature\Constraint\Unconstrained;
use ArchIM\Product\Feature\FeatureValueType;
use ArchIM\Product\Feature\ProductFeatureType;
use ArchIM\Product\Feature\ProductFeatureTypeDefinition;
use ArchIM\Product\ProductBuilder;
use ArchIM\Product\ProductDescription;
use ArchIM\Product\ProductMetadata;
use ArchIM\Product\ProductName;
use ArchIM\Product\ProductTrackingStrategy;
use ArchIM\Product\ProductType;
use ArchIM\Product\TextualProductIdentifier;
use ArchIM\Quantity\Unit;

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
