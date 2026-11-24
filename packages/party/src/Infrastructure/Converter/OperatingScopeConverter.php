<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Infrastructure\Converter;

use ByDomain\ArchIM\Party\Capability\OperatingScope\LocationScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\OperatingScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\ProductScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\ProtocolScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\QuantityPeriod;
use ByDomain\ArchIM\Party\Capability\OperatingScope\QuantityScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\ResourceScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\SkillLevelScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\TechnologyScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\TemporalProductScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\TemporalScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\TemporalTechnologyScope;
use ByDomain\ArchIM\Validity;
use Ecotone\Messaging\Attribute\Converter;

final class OperatingScopeConverter
{
    /**
     * @param array{scopeType: string, data: array<string, mixed>} $value
     */
    #[Converter]
    public function convertTo(array $value): OperatingScope
    {
        $data = $value['data'];

        return match ($value['scopeType']) {
            'LOCATION' => new LocationScope($data['locations']),
            'PRODUCT' => new ProductScope($data['products']),
            'TEMPORAL_PRODUCT' => new TemporalProductScope(
                $data['scopeId'],
                Validity::between(
                    new \DateTimeImmutable('@' . $data['validFrom']),
                    new \DateTimeImmutable('@' . $data['validTo']),
                ),
            ),
            'PROTOCOL' => new ProtocolScope($data['protocols']),
            'QUANTITY' => new QuantityScope(
                $data['maxQuantity'],
                QuantityPeriod::from($data['period']),
            ),
            'RESOURCE' => new ResourceScope($data['resources']),
            'SKILL_LEVEL' => new SkillLevelScope($data['level'], $data['rank']),
            'TECHNOLOGY' => new TechnologyScope($data['technologies']),
            'TEMPORAL_TECHNOLOGY' => new TemporalTechnologyScope(
                $data['techScopeId'],
                Validity::between(
                    new \DateTimeImmutable('@' . $data['validFrom']),
                    new \DateTimeImmutable('@' . $data['validTo']),
                ),
            ),
            'TEMPORAL' => new TemporalScope(
                $data['days'],
                $data['startTime'],
                $data['endTime'],
            ),
            default => throw new \InvalidArgumentException(
                'Unknown OperatingScope discriminator: ' . $value['scopeType'],
            ),
        };
    }

    /**
     * @return array{scopeType: string, data: array<string, mixed>}
     */
    #[Converter]
    public function convertFrom(OperatingScope $scope): array
    {
        return [
            'scopeType' => $scope->scopeType(),
            'data' => match (true) {
                $scope instanceof LocationScope => ['locations' => $scope->locations],
                $scope instanceof ProductScope => ['products' => $scope->products],
                $scope instanceof TemporalProductScope => [
                    'scopeId' => $scope->scopeId,
                    'validFrom' => $scope->validity->validFrom->getTimestamp(),
                    'validTo' => $scope->validity->validTo->getTimestamp(),
                ],
                $scope instanceof ProtocolScope => ['protocols' => $scope->protocols],
                $scope instanceof QuantityScope => [
                    'maxQuantity' => $scope->maxQuantity,
                    'period' => $scope->period->value,
                ],
                $scope instanceof ResourceScope => ['resources' => $scope->resources],
                $scope instanceof SkillLevelScope => [
                    'level' => $scope->level,
                    'rank' => $scope->rank,
                ],
                $scope instanceof TechnologyScope => ['technologies' => $scope->technologies],
                $scope instanceof TemporalTechnologyScope => [
                    'techScopeId' => $scope->techScopeId,
                    'validFrom' => $scope->validity->validFrom->getTimestamp(),
                    'validTo' => $scope->validity->validTo->getTimestamp(),
                ],
                $scope instanceof TemporalScope => [
                    'days' => $scope->days,
                    'startTime' => $scope->startTime,
                    'endTime' => $scope->endTime,
                ],
                default => throw new \InvalidArgumentException(
                    'Unknown OperatingScope concrete class: ' . $scope::class,
                ),
            },
        ];
    }
}
