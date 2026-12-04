<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability;

use ArchIM\Party\Capability\OperatingScope\ProductScope;
use Assert\InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ScopeRequirementTest extends TestCase
{
    #[Test]
    public function should_expose_scope_type_and_required_scope(): void
    {
        $scope = ProductScope::of('dairy');
        $requirement = new ScopeRequirement('PRODUCT', $scope);

        self::assertSame('PRODUCT', $requirement->scopeType);
        self::assertSame($scope, $requirement->requiredScope);
    }

    #[Test]
    public function should_throw_when_scope_type_blank(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Scope type cannot be blank');
        new ScopeRequirement('   ', ProductScope::of('dairy'));
    }

    #[Test]
    public function should_throw_when_scope_type_disagrees_with_required_scope(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ScopeRequirement('LOCATION', ProductScope::of('dairy'));
    }

    #[Test]
    public function should_throw_when_capability_type_blank(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Capability type name cannot be blank');
        CapabilityType::of('   ');
    }
}
