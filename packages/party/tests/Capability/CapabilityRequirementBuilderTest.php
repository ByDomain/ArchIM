<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability;

use ByDomain\ArchIM\Party\Capability\OperatingScope\ProductScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\TechnologyScope;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CapabilityRequirementBuilderTest extends TestCase
{
    #[Test]
    public function should_build_requirement_with_no_scopes(): void
    {
        $requirement = CapabilityRequirement::requiring('service.coffee-machines')->build();

        self::assertSame('service.coffee-machines', $requirement->requiredType->asString());
        self::assertSame([], $requirement->scopeRequirements);
    }

    #[Test]
    public function should_build_requirement_with_scope_requirements(): void
    {
        $requirement = CapabilityRequirement::requiring('service.coffee-machines')
            ->withScope(ProductScope::of('dairy'))
            ->withScope(TechnologyScope::of('freezing'))
            ->build()
        ;

        self::assertCount(2, $requirement->scopeRequirements);
        self::assertSame('PRODUCT', $requirement->scopeRequirements[0]->scopeType);
        self::assertSame('TECHNOLOGY', $requirement->scopeRequirements[1]->scopeType);
    }

    #[Test]
    public function should_accept_capability_type_vo_via_requiring_factory(): void
    {
        $type = CapabilityType::of('x');
        $requirement = CapabilityRequirement::requiring($type)->build();

        self::assertSame($type, $requirement->requiredType);
    }
}
