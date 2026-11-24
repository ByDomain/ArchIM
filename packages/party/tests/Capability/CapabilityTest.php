<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\Capability;

use ByDomain\ArchIM\Party\Capability\OperatingScope\LocationScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\ProductScope;
use ByDomain\ArchIM\Party\Capability\OperatingScope\TechnologyScope;
use ByDomain\ArchIM\Party\PublishedLanguage\CapabilityId;
use ByDomain\ArchIM\Party\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Validity;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CapabilityTest extends TestCase
{
    #[Test]
    public function should_build_with_scopes_and_validity(): void
    {
        $partyId = PartyId::random();
        $capability = Capability::forParty($partyId)
            ->type('service.coffee-machines')
            ->withScope(ProductScope::of('dairy', 'meat'))
            ->withScope(TechnologyScope::of('freezing'))
            ->build()
        ;

        self::assertTrue($partyId->equals($capability->partyId));
        self::assertSame('service.coffee-machines', $capability->type->asString());
        self::assertCount(2, $capability->scopes);
    }

    #[Test]
    public function should_look_up_scope_by_class(): void
    {
        $product = ProductScope::of('dairy');
        $tech = TechnologyScope::of('freezing');
        $capability = Capability::forParty(PartyId::random())
            ->type('service.coffee-machines')
            ->withScope($product)
            ->withScope($tech)
            ->build()
        ;

        self::assertSame($product, $capability->scope(ProductScope::class));
        self::assertSame($tech, $capability->scope(TechnologyScope::class));
        self::assertNull($capability->scope(LocationScope::class));
    }

    #[Test]
    public function should_report_has_scope(): void
    {
        $capability = Capability::forParty(PartyId::random())
            ->type('x')
            ->withScope(ProductScope::of('dairy'))
            ->build()
        ;

        self::assertTrue($capability->hasScope(ProductScope::class));
        self::assertFalse($capability->hasScope(TechnologyScope::class));
    }

    #[Test]
    public function should_satisfy_requirement_when_type_matches_and_no_scope_constraints(): void
    {
        $capability = Capability::forParty(PartyId::random())
            ->type('service.coffee-machines')
            ->build()
        ;
        $requirement = CapabilityRequirement::requiring('service.coffee-machines')->build();

        self::assertTrue($capability->satisfies($requirement));
    }

    #[Test]
    public function should_not_satisfy_requirement_when_type_differs(): void
    {
        $capability = Capability::forParty(PartyId::random())
            ->type('service.coffee-machines')
            ->build()
        ;
        $requirement = CapabilityRequirement::requiring('service.installation')->build();

        self::assertFalse($capability->satisfies($requirement));
    }

    #[Test]
    public function should_not_satisfy_requirement_when_not_currently_valid(): void
    {
        $expired = Validity::until(new \DateTimeImmutable('2020-01-01'));
        $capability = Capability::forParty(PartyId::random())
            ->type('x')
            ->validity($expired)
            ->build()
        ;
        $requirement = CapabilityRequirement::requiring('x')->build();

        self::assertFalse($capability->satisfies($requirement));
    }

    #[Test]
    public function should_satisfy_requirement_when_all_scope_requirements_met(): void
    {
        $capability = Capability::forParty(PartyId::random())
            ->type('service.coffee-machines')
            ->withScope(ProductScope::of('dairy', 'meat', 'bakery'))
            ->withScope(TechnologyScope::of('freezing', 'canning'))
            ->build()
        ;
        $requirement = CapabilityRequirement::requiring('service.coffee-machines')
            ->withScope(ProductScope::of('dairy'))
            ->withScope(TechnologyScope::of('freezing'))
            ->build()
        ;

        self::assertTrue($capability->satisfies($requirement));
    }

    #[Test]
    public function should_not_satisfy_requirement_when_scope_missing(): void
    {
        $capability = Capability::forParty(PartyId::random())
            ->type('service.coffee-machines')
            ->withScope(ProductScope::of('dairy'))
            ->build()
        ;
        $requirement = CapabilityRequirement::requiring('service.coffee-machines')
            ->withScope(ProductScope::of('meat'))
            ->build()
        ;

        self::assertFalse($capability->satisfies($requirement));
    }

    #[Test]
    public function should_not_satisfy_requirement_when_required_scope_type_absent(): void
    {
        $capability = Capability::forParty(PartyId::random())
            ->type('service.coffee-machines')
            ->withScope(ProductScope::of('dairy'))
            ->build()
        ;
        $requirement = CapabilityRequirement::requiring('service.coffee-machines')
            ->withScope(TechnologyScope::of('freezing'))
            ->build()
        ;

        self::assertFalse($capability->satisfies($requirement));
    }

    #[Test]
    public function should_satisfy_at_future_instant_when_validity_covers_it(): void
    {
        $validity = Validity::between(
            new \DateTimeImmutable('2020-01-01'),
            new \DateTimeImmutable('2030-01-01'),
        );
        $capability = Capability::forParty(PartyId::random())
            ->type('x')
            ->validity($validity)
            ->build()
        ;
        $requirement = CapabilityRequirement::requiring('x')->build();

        self::assertTrue($capability->satisfiesAt($requirement, new \DateTimeImmutable('2025-06-15')));
    }

    #[Test]
    public function should_not_satisfy_at_instant_outside_validity_window(): void
    {
        $validity = Validity::until(new \DateTimeImmutable('2020-01-01'));
        $capability = Capability::forParty(PartyId::random())
            ->type('x')
            ->validity($validity)
            ->build()
        ;
        $requirement = CapabilityRequirement::requiring('x')->build();

        self::assertFalse($capability->satisfiesAt($requirement, new \DateTimeImmutable('2025-06-15')));
    }

    #[Test]
    public function should_be_equal_when_ids_match(): void
    {
        $id = CapabilityId::random();
        $partyId = PartyId::random();
        $a = Capability::create($id, $partyId, CapabilityType::of('x'), [], Validity::always());
        $b = Capability::create($id, $partyId, CapabilityType::of('y'), [ProductScope::of('dairy')], Validity::always());

        self::assertTrue($a->equals($b));
        self::assertFalse($a->equals(null));
        self::assertFalse($a->equals('string'));
    }

    #[Test]
    public function should_truncate_validity_to_when_invalidated(): void
    {
        $partyId = PartyId::random();
        $capability = Capability::create(
            CapabilityId::random(),
            $partyId,
            CapabilityType::of('x'),
            [ProductScope::of('dairy')],
            Validity::always(),
        );
        $invalidatedAt = new \DateTimeImmutable('2026-06-01 09:00:00');

        $invalidated = $capability->invalidateAt($invalidatedAt);

        self::assertEquals($invalidatedAt, $invalidated->validity->validTo);
        self::assertSame($capability->validity->validFrom, $invalidated->validity->validFrom);
        self::assertSame($capability->id, $invalidated->id);
        self::assertSame($capability->scopes, $invalidated->scopes);
    }

    #[Test]
    public function should_have_same_content_when_type_scopes_and_validity_match(): void
    {
        $partyId = PartyId::random();
        $a = Capability::create(
            CapabilityId::random(),
            $partyId,
            CapabilityType::of('x'),
            [ProductScope::of('dairy', 'meat')],
            Validity::always(),
        );
        $b = Capability::create(
            CapabilityId::random(),
            $partyId,
            CapabilityType::of('x'),
            [ProductScope::of('dairy', 'meat')],
            Validity::always(),
        );

        self::assertTrue($a->hasSameContentAs($b));
    }

    #[Test]
    public function should_not_have_same_content_when_type_differs(): void
    {
        $partyId = PartyId::random();
        $a = Capability::create(CapabilityId::random(), $partyId, CapabilityType::of('x'), [], Validity::always());
        $b = Capability::create(CapabilityId::random(), $partyId, CapabilityType::of('y'), [], Validity::always());

        self::assertFalse($a->hasSameContentAs($b));
    }

    #[Test]
    public function should_not_have_same_content_when_scopes_differ(): void
    {
        $partyId = PartyId::random();
        $a = Capability::create(
            CapabilityId::random(),
            $partyId,
            CapabilityType::of('x'),
            [ProductScope::of('dairy')],
            Validity::always(),
        );
        $b = Capability::create(
            CapabilityId::random(),
            $partyId,
            CapabilityType::of('x'),
            [ProductScope::of('dairy', 'meat')],
            Validity::always(),
        );

        self::assertFalse($a->hasSameContentAs($b));
    }

    #[Test]
    public function should_not_have_same_content_when_validity_differs(): void
    {
        $partyId = PartyId::random();
        $a = Capability::create(
            CapabilityId::random(),
            $partyId,
            CapabilityType::of('x'),
            [],
            Validity::until(new \DateTimeImmutable('2026-12-31')),
        );
        $b = Capability::create(
            CapabilityId::random(),
            $partyId,
            CapabilityType::of('x'),
            [],
            Validity::until(new \DateTimeImmutable('2027-12-31')),
        );

        self::assertFalse($a->hasSameContentAs($b));
    }
}
