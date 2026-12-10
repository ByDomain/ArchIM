<?php

declare(strict_types=1);

namespace ArchIM\Party\Capability;

use ArchIM\Party\Capabilities;
use ArchIM\Party\Capability\CapabilityDefiningPolicy\AlwaysAllowCapabilityDefiningPolicy;
use ArchIM\Party\Capability\CapabilityDefiningPolicy\CapabilityDefiningPolicy;
use ArchIM\Party\Capability\OperatingScope\LocationScope;
use ArchIM\Party\Capability\OperatingScope\ProductScope;
use ArchIM\Party\Capability\OperatingScope\ProtocolScope;
use ArchIM\Party\Capability\OperatingScope\TechnologyScope;
use ArchIM\Party\Event\CapabilityAdded;
use ArchIM\Party\Event\CapabilityInvalidated;
use ArchIM\Party\PartyServices;
use ArchIM\Party\PrivateEvents;
use ArchIM\Party\PublishedLanguage\CapabilitiesGateway;
use ArchIM\Party\PublishedLanguage\CapabilityId;
use ArchIM\Party\PublishedLanguage\Command\AddCapability;
use ArchIM\Party\PublishedLanguage\Command\InvalidateCapability;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Testing\FlowTestSupportMother;
use ArchIM\Validity;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CapabilitiesTest extends TestCase
{
    private const string FIXED_TIME = '2026-04-24 12:00:00';

    #[Test]
    public function should_create_aggregate_and_emit_added_event_on_first_add(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $capability = Capability::forParty($partyId)
            ->type('service.coffee-machines')
            ->withScope(TechnologyScope::of('espresso', 'drip'))
            ->withScope(ProductScope::of('grinder', 'brewer'))
            ->build()
        ;
        $addedAt = new \DateTimeImmutable(self::FIXED_TIME);

        $ecotone
            ->getGateway(CapabilitiesGateway::class)
            ->addCapability(new AddCapability($partyId, $capability, $addedAt))
        ;

        self::assertEquals(
            [new CapabilityAdded(
                partyId: $partyId,
                capability: $capability,
                addedAt: $addedAt,
            )],
            PrivateEvents::recordedBy($ecotone),
        );
    }

    #[Test]
    public function should_emit_added_event_on_subsequent_add_to_existing_aggregate(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $first = Capability::forParty($partyId)
            ->type('service.coffee-machines')
            ->withScope(TechnologyScope::of('espresso', 'drip'))
            ->withScope(ProductScope::of('grinder', 'brewer'))
            ->build()
        ;
        $second = Capability::forParty($partyId)
            ->type('service.coffee-machines')
            ->withScope(ProductScope::of('grinder', 'brewer'))
            ->build()
        ;
        $addedAt = new \DateTimeImmutable();

        $gateway = $ecotone->getGateway(CapabilitiesGateway::class);
        $gateway->addCapability(new AddCapability($partyId, $first, $addedAt));

        self::assertEquals(
            [
                new CapabilityAdded($partyId, $first, $addedAt),
            ],
            PrivateEvents::recordedBy($ecotone),
        );

        $gateway->addCapability(new AddCapability($partyId, $second, $addedAt));

        self::assertEquals(
            [
                new CapabilityAdded($partyId, $second, $addedAt),
            ],
            PrivateEvents::recordedBy($ecotone),
        );

        $gateway->addCapability(new AddCapability($partyId, $first, $addedAt));
        self::assertEquals([], PrivateEvents::recordedBy($ecotone));

        $gateway->addCapability(new AddCapability($partyId, $second, $addedAt));
        self::assertEquals([], PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function should_invalidate_existing_capability_by_setting_validity_to(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $capability = Capability::forParty($partyId)
            ->type('service.coffee-machines')
            ->withScope(ProductScope::of('grinder', 'brewer'))
            ->build()
        ;
        $validTo = new \DateTimeImmutable('2026-06-01 09:00:00'); // business end, recorded on another day

        $gateway = $ecotone->getGateway(CapabilitiesGateway::class);
        $gateway->addCapability(new AddCapability($partyId, $capability, new \DateTimeImmutable()));

        $ecotone->discardRecordedMessages();

        $gateway->invalidateCapability(new InvalidateCapability($partyId, $capability->id, $validTo, invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertEquals(
            [new CapabilityInvalidated(
                partyId: $partyId,
                capabilityId: $capability->id,
                validTo: $validTo,
                invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME),
            )],
            PrivateEvents::recordedBy($ecotone),
        );

        $gateway->invalidateCapability(new InvalidateCapability($partyId, $capability->id, $validTo, invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertEquals([], PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function should_end_a_capability_at_its_start_when_invalidating_before_it(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $capability = Capability::forParty($partyId)
            ->type('service.coffee-machines')
            ->withScope(ProductScope::of('grinder', 'brewer'))
            ->validFrom(new \DateTimeImmutable('2026-05-01'))
            ->build()
        ;
        $gateway = $ecotone->getGateway(CapabilitiesGateway::class);
        $gateway->addCapability(new AddCapability($partyId, $capability, new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $gateway->invalidateCapability(new InvalidateCapability($partyId, $capability->id, validTo: new \DateTimeImmutable('2026-04-01'), invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertEquals(
            [new CapabilityInvalidated($partyId, $capability->id, new \DateTimeImmutable('2026-05-01'), new \DateTimeImmutable(self::FIXED_TIME))],
            PrivateEvents::recordedBy($ecotone),
            'valid at no moment after its start',
        );

        $gateway->invalidateCapability(new InvalidateCapability($partyId, $capability->id, validTo: new \DateTimeImmutable('2026-04-01'), invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        self::assertSame([], PrivateEvents::recordedBy($ecotone), 'ended at its start already');
    }

    #[Test]
    public function should_refuse_other_content_under_the_id_of_a_capability(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $id = CapabilityId::random();
        $gateway = $ecotone->getGateway(CapabilitiesGateway::class);
        $gateway->addCapability(new AddCapability($partyId, Capability::forParty($partyId)->withCapabilityId($id)->type('service')->withScope(LocationScope::of('PL-MA'))->build(), new \DateTimeImmutable(self::FIXED_TIME)));
        PrivateEvents::recordedBy($ecotone);

        try {
            $gateway->addCapability(new AddCapability($partyId, Capability::forParty($partyId)->withCapabilityId($id)->type('service')->withScope(LocationScope::of('PL-SL'))->build(), new \DateTimeImmutable(self::FIXED_TIME)));
            self::fail('Other content under the id of a capability is refused');
        } catch (\DomainException $refused) {
            self::assertSame(\sprintf('Capability %s is already added with other content', $id), $refused->getMessage());
        }

        self::assertSame([], PrivateEvents::recordedBy($ecotone));
        self::assertSame(['PL-MA'], $gateway->capabilitiesOf($partyId)[0]->scope(LocationScope::class)?->locations);
    }

    #[Test]
    public function should_refuse_the_content_of_another_capability_under_another_id(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $gateway = $ecotone->getGateway(CapabilitiesGateway::class);
        $gateway->addCapability(new AddCapability($partyId, Capability::forParty($partyId)->type('service')->withScope(LocationScope::of('PL-MA'))->build(), new \DateTimeImmutable(self::FIXED_TIME)));
        PrivateEvents::recordedBy($ecotone);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('has the content of another capability of party');
        $gateway->addCapability(new AddCapability($partyId, Capability::forParty($partyId)->type('service')->withScope(LocationScope::of('PL-MA'))->build(), new \DateTimeImmutable(self::FIXED_TIME)));
    }

    #[Test]
    public function should_invalidate_a_capability_from_its_first_instant(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $capability = Capability::forParty($partyId)
            ->type('service.coffee-machines')
            ->withScope(ProductScope::of('grinder', 'brewer'))
            ->validFrom(new \DateTimeImmutable('2026-05-01'))
            ->build()
        ;
        $gateway = $ecotone->getGateway(CapabilitiesGateway::class);
        $gateway->addCapability(new AddCapability($partyId, $capability, new \DateTimeImmutable(self::FIXED_TIME)));
        $ecotone->discardRecordedMessages();

        $gateway->invalidateCapability(new InvalidateCapability($partyId, $capability->id, validTo: new \DateTimeImmutable('2026-05-01'), invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(1, PrivateEvents::recordedBy($ecotone), 'a capability of one instant');
    }

    #[Test]
    public function should_keep_capability_valid_until_its_business_end_not_until_the_operation_date(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $capability = Capability::forParty($partyId)
            ->type('service.coffee-machines')
            ->withScope(ProductScope::of('grinder', 'brewer'))
            ->build()
        ;
        $gateway = $ecotone->getGateway(CapabilitiesGateway::class);
        $gateway->addCapability(new AddCapability($partyId, $capability, new \DateTimeImmutable(self::FIXED_TIME)));

        $gateway->invalidateCapability(new InvalidateCapability($partyId, $capability->id, validTo: new \DateTimeImmutable('2026-12-31'), invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertCount(1, $gateway->capabilitiesValidAt($partyId, new \DateTimeImmutable('2026-06-01')), 'still valid after the operation date');
        self::assertCount(0, $gateway->capabilitiesValidAt($partyId, new \DateTimeImmutable('2027-01-01')));
    }

    #[Test]
    public function should_emit_no_event_when_invalidating_unknown_capability_id(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $capability = Capability::forParty($partyId)
            ->type('service.coffee-machines')
            ->withCapabilityId(CapabilityId::random())
            ->withScope(ProductScope::of('grinder', 'brewer'))
            ->build()
        ;

        $gateway = $ecotone->getGateway(CapabilitiesGateway::class);
        $gateway->addCapability(new AddCapability($partyId, $capability, new \DateTimeImmutable()));

        $ecotone->discardRecordedMessages();

        $gateway->invalidateCapability(new InvalidateCapability($partyId, CapabilityId::random(), new \DateTimeImmutable('2026-06-01'), invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertEquals([], PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function should_keep_invalidated_capability_in_aggregate_state(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $capability = Capability::forParty($partyId)
            ->type('service.coffee-machines')
            ->withScope(ProductScope::of('grinder', 'brewer'))
            ->build()
        ;
        $invalidatedAt = new \DateTimeImmutable('2026-06-01 09:00:00');

        $gateway = $ecotone->getGateway(CapabilitiesGateway::class);

        $gateway->addCapability(new AddCapability($partyId, $capability, new \DateTimeImmutable()));
        $gateway->invalidateCapability(new InvalidateCapability($partyId, $capability->id, $invalidatedAt, invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertEquals(
            [
                $capability->invalidateAt($invalidatedAt),
            ],
            $gateway->capabilitiesOf($partyId),
        );
    }

    #[Test]
    public function should_refuse_a_first_capability_the_policy_does_not_allow(): void
    {
        $policy = new class implements CapabilityDefiningPolicy {
            public function isCapabilityAdditionAllowedFor(array $capabilities, Capability $capability): bool
            {
                return false;
            }
        };
        $ecotone = $this->bootstrapEcotone($policy);
        $partyId = PartyId::random();

        $capability = Capability::forParty($partyId)->type('service.coffee-machines')->build();

        try {
            $ecotone
            ->getGateway(CapabilitiesGateway::class)
            ->addCapability(new AddCapability($partyId, $capability, new \DateTimeImmutable(self::FIXED_TIME)))
            ;
            self::fail('A capability the policy does not allow is refused');
        } catch (\DomainException $refused) {
            self::assertSame(\sprintf("Capability %s is not allowed alongside the party's other capabilities", $capability->id), $refused->getMessage());
        }

        self::assertEquals([], PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function should_refuse_a_later_capability_the_policy_does_not_allow(): void
    {
        $policy = new class implements CapabilityDefiningPolicy {
            public function isCapabilityAdditionAllowedFor(array $capabilities, Capability $capability): bool
            {
                return $capabilities === [];
            }
        };
        $ecotone = $this->bootstrapEcotone($policy);
        $partyId = PartyId::random();

        $capabilityA = Capability::forParty($partyId)
            ->type('test')
            ->withScope(ProtocolScope::of('test'))
            ->build()
        ;

        $ecotone
            ->getGateway(CapabilitiesGateway::class)
            ->addCapability(new AddCapability($partyId, $capabilityA, new \DateTimeImmutable()))
        ;

        $ecotone->discardRecordedMessages();

        $capabilityB = Capability::forParty($partyId)
            ->type('test')
            ->withScope(ProtocolScope::of('other'))
            ->build()
        ;

        try {
            $ecotone
                ->getGateway(CapabilitiesGateway::class)
                ->addCapability(new AddCapability($partyId, $capabilityB, new \DateTimeImmutable()))
            ;
            self::fail('A capability the policy does not allow is refused');
        } catch (\DomainException) {
        }

        self::assertEquals([], PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function should_return_all_capabilities_for_party_via_gateway(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $first = Capability::forParty($partyId)
            ->type('test')
            ->withScope(ProtocolScope::of('test'))
            ->build()
        ;
        $second = Capability::forParty($partyId)
            ->type('test')
            ->withScope(ProtocolScope::of('test-2'))
            ->build()
        ;

        $gateway = $ecotone->getGateway(CapabilitiesGateway::class);
        $gateway->addCapability(new AddCapability($partyId, $first, new \DateTimeImmutable('2026-01-01')));
        $gateway->addCapability(new AddCapability($partyId, $second, new \DateTimeImmutable('2026-02-01')));
        $gateway->invalidateCapability(new InvalidateCapability($partyId, $first->id, $invalidatedAt = new \DateTimeImmutable('2026-03-01'), invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)));

        self::assertEquals(
            [$first->invalidateAt($invalidatedAt), $second],
            $gateway->capabilitiesOf($partyId),
        );

        self::assertEquals(
            [$first->invalidateAt($invalidatedAt), $second],
            $gateway->capabilitiesValidAt($partyId, new \DateTimeImmutable('2026-02-28')),
        );

        self::assertEquals(
            [$first->invalidateAt($invalidatedAt), $second],
            $gateway->capabilitiesValidAt($partyId, new \DateTimeImmutable('2026-03-01')),
        );

        self::assertEquals(
            [$second],
            $gateway->capabilitiesValidAt($partyId, new \DateTimeImmutable('2026-03-02')),
        );
    }

    #[Test]
    public function should_filter_capabilities_by_type_via_gateway(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $partyId = PartyId::random();
        $test1 = Capability::forParty($partyId)
            ->type('test')
            ->withScope(ProtocolScope::of('test-1'))
            ->validFrom(new \DateTimeImmutable('2026-01-01'))
            ->build()
        ;
        $test2 = Capability::forParty($partyId)
            ->type('test')
            ->withScope(ProtocolScope::of('test-2'))
            ->validFrom(new \DateTimeImmutable('2026-02-01'))
            ->build()
        ;
        $test3 = Capability::forParty($partyId)
            ->type('test')
            ->withScope(ProtocolScope::of('test-3'))
            ->validity(Validity::always())
            ->build()
        ;

        $gateway = $ecotone->getGateway(CapabilitiesGateway::class);

        $gateway->addCapability(new AddCapability($partyId, $test1, new \DateTimeImmutable('2026-01-01')));
        $gateway->addCapability(new AddCapability($partyId, $test2, new \DateTimeImmutable('2026-02-01')));
        $gateway->addCapability(new AddCapability($partyId, $test3, new \DateTimeImmutable('2026-01-15')));

        self::assertEquals(
            [$test3, $test1, $test2],
            $gateway->capabilitiesOf($partyId, CapabilityType::of('test')),
        );
    }

    #[Test]
    public function should_scope_query_to_the_requested_party(): void
    {
        $gateway = $this
            ->bootstrapEcotone()
            ->getGateway(CapabilitiesGateway::class)
        ;

        $partyACapability = Capability::forParty($partyA = PartyId::random())
            ->type('test')
            ->withScope(ProtocolScope::of('test-1'))
            ->build()
        ;

        $partyBCapability = Capability::forParty($partyB = PartyId::random())
            ->type('test')
            ->withScope(ProtocolScope::of('test-2'))
            ->build()
        ;

        $gateway->addCapability(new AddCapability($partyA, $partyACapability, new \DateTimeImmutable()));
        $gateway->addCapability(new AddCapability($partyB, $partyBCapability, new \DateTimeImmutable()));

        self::assertEquals([$partyACapability], $gateway->capabilitiesOf($partyA));
        self::assertEquals([$partyBCapability], $gateway->capabilitiesOf($partyB));
    }

    #[Test]
    public function should_round_trip_polymorphic_scopes_through_event_store(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $capability = Capability::forParty($partyId = PartyId::random())
            ->type('test')
            ->withScope(ProductScope::of('dairy', 'meat'))
            ->withScope(TechnologyScope::of('freezing'))
            ->build()
        ;

        $gateway = $ecotone->getGateway(CapabilitiesGateway::class);
        $gateway->addCapability(new AddCapability($partyId, $capability, new \DateTimeImmutable()));

        self::assertEquals([$capability], $gateway->capabilitiesOf($partyId));
    }

    private function bootstrapEcotone(?CapabilityDefiningPolicy $policy = null): FlowTestSupport
    {
        return FlowTestSupportMother::createBuilder()
            ->withClassesToResolve([
                Capabilities::class,
                CapabilitiesGateway::class,
                ...PartyServices::modelClasses(),
            ])
            ->withContainer([
                ...PartyServices::all(),
                CapabilityDefiningPolicy::class => $policy ?? new AlwaysAllowCapabilityDefiningPolicy(),
            ])
            ->withInMemoryEventSourcedRepository()
            ->build()
        ;
    }
}
