<?php

declare(strict_types=1);

namespace ArchIM\Party\PartyRelationship;

use ArchIM\Party\Event\PartyRelationshipAdded;
use ArchIM\Party\Event\PartyRelationshipInvalidated;
use ArchIM\Party\PartyRelationship;
use ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\AlwaysAllowPartyRelationshipDefiningPolicy;
use ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\PartyRelationshipDefiningPolicy;
use ArchIM\Party\PartyServices;
use ArchIM\Party\PrivateEvents;
use ArchIM\Party\PublishedLanguage\Command\AddPartyRelationship;
use ArchIM\Party\PublishedLanguage\Command\InvalidatePartyRelationship;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\PublishedLanguage\PartyRelationshipGateway;
use ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use ArchIM\Party\Roles\HeadOffice;
use ArchIM\Party\Roles\PartyRole;
use ArchIM\Party\Roles\Role;
use ArchIM\Party\Roles\Subsidiary;
use ArchIM\Testing\FlowTestSupportMother;
use ArchIM\Validity;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PartyRelationshipTest extends TestCase
{
    private const string FIXED_TIME = '2026-04-18 10:00:00';

    #[Test]
    public function should_emit_party_relationship_added_event(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $id = PartyRelationshipId::random();
        $from = new PartyRole(PartyId::random(), new Role(new Subsidiary()));
        $to = new PartyRole(PartyId::random(), new Role(new HeadOffice()));
        $name = RelationshipName::of('subsidiary-of');
        $validity = Validity::from(new \DateTimeImmutable('2026-04-01'));

        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::ADD_PARTY_RELATIONSHIP,
            new AddPartyRelationship($id, $from, $to, $name, $validity, new \DateTimeImmutable(self::FIXED_TIME)),
        );

        self::assertEquals(
            [
                new PartyRelationshipAdded(
                    partyRelationshipId: $id,
                    from: $from,
                    to: $to,
                    name: $name,
                    validity: $validity,
                    addedAt: new \DateTimeImmutable(self::FIXED_TIME),
                ),
            ],
            PrivateEvents::recordedBy($ecotone),
        );
    }

    #[Test]
    public function should_preserve_explicit_validity_on_aggregate(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $validity = new Validity(
            new \DateTimeImmutable('2026-01-01'),
            new \DateTimeImmutable('2027-01-01'),
        );

        $id = PartyRelationshipId::random();
        $from = new PartyRole(PartyId::random(), new Role(new Subsidiary()));
        $to = new PartyRole(PartyId::random(), new Role(new HeadOffice()));
        $name = RelationshipName::of('subsidiary-of');

        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::ADD_PARTY_RELATIONSHIP,
            new AddPartyRelationship($id, $from, $to, $name, $validity, new \DateTimeImmutable(self::FIXED_TIME)),
        );

        $aggregate = $ecotone->getAggregate(PartyRelationship::class, $id);
        self::assertTrue($aggregate->validity()->equals($validity));
    }

    #[Test]
    public function should_refuse_a_relationship_the_policy_does_not_allow(): void
    {
        $ecotone = $this->bootstrapEcotone(new class implements PartyRelationshipDefiningPolicy {
            public function canDefineFor(PartyRole $from, PartyRole $to, RelationshipName $name): bool
            {
                return false;
            }
        });
        $from = PartyId::random();
        $to = PartyId::random();

        try {
            $ecotone->sendCommandWithRoutingKey(
                PartyRelationshipGateway::ADD_PARTY_RELATIONSHIP,
                new AddPartyRelationship(
                    partyRelationshipId: PartyRelationshipId::random(),
                    from: new PartyRole($from, new Role(new Subsidiary())),
                    to: new PartyRole($to, new Role(new HeadOffice())),
                    name: RelationshipName::of('subsidiary-of'),
                    validity: Validity::always(),
                    addedAt: new \DateTimeImmutable(self::FIXED_TIME),
                ),
            );
            self::fail('A relationship the policy does not allow is refused');
        } catch (\DomainException $refused) {
            self::assertSame(\sprintf('Relationship subsidiary-of is not allowed between party %s as subsidiary and party %s as head-office', $from, $to), $refused->getMessage());
        }

        self::assertCount(0, PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function should_emit_party_relationship_invalidated_event(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $id = PartyRelationshipId::random();
        $from = new PartyRole(PartyId::random(), new Role(new Subsidiary()));
        $to = new PartyRole(PartyId::random(), new Role(new HeadOffice()));
        $name = RelationshipName::of('subsidiary-of');
        $validity = Validity::from(new \DateTimeImmutable('2026-04-01'));
        $validTo = new \DateTimeImmutable('2026-04-10'); // ended earlier than the day it was recorded

        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::ADD_PARTY_RELATIONSHIP,
            new AddPartyRelationship(
                partyRelationshipId: $id,
                from: $from,
                to: $to,
                name: $name,
                validity: $validity,
                addedAt: new \DateTimeImmutable(self::FIXED_TIME),
            ),
        );
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::INVALIDATE_PARTY_RELATIONSHIP,
            new InvalidatePartyRelationship(partyRelationshipId: $id, validTo: $validTo, invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        );

        self::assertEquals(
            [
                new PartyRelationshipInvalidated(
                    partyRelationshipId: $id,
                    name: $name,
                    from: $from,
                    to: $to,
                    validTo: $validTo,
                    invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME),
                ),
            ],
            PrivateEvents::recordedBy($ecotone),
        );

        $aggregate = $ecotone->getAggregate(PartyRelationship::class, $id);
        self::assertTrue($aggregate->validity()->equals(new Validity($validity->validFrom, $validTo)));
    }

    #[Test]
    public function should_invalidate_a_relationship_from_its_first_instant_but_not_at_the_end_it_has(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $id = PartyRelationshipId::random();
        $validFrom = new \DateTimeImmutable('2026-04-01');
        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::ADD_PARTY_RELATIONSHIP,
            new AddPartyRelationship($id, new PartyRole(PartyId::random(), new Role(new Subsidiary())), new PartyRole(PartyId::random(), new Role(new HeadOffice())), RelationshipName::of('subsidiary-of'), Validity::between($validFrom, new \DateTimeImmutable('2026-12-31')), new \DateTimeImmutable(self::FIXED_TIME)),
        );
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(PartyRelationshipGateway::INVALIDATE_PARTY_RELATIONSHIP, new InvalidatePartyRelationship(partyRelationshipId: $id, validTo: new \DateTimeImmutable('2026-12-31'), invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        self::assertSame([], PrivateEvents::recordedBy($ecotone), 'the end it already has');

        $ecotone->sendCommandWithRoutingKey(PartyRelationshipGateway::INVALIDATE_PARTY_RELATIONSHIP, new InvalidatePartyRelationship(partyRelationshipId: $id, validTo: $validFrom, invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)));
        self::assertCount(1, PrivateEvents::recordedBy($ecotone), 'a relationship of one instant');
    }

    #[Test]
    public function should_emit_no_event_when_invalidating_already_invalidated_relationship(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $id = PartyRelationshipId::random();
        $firstInvalidation = new \DateTimeImmutable('2026-04-18 10:00:00');
        $secondInvalidation = new \DateTimeImmutable('2026-04-20 10:00:00');

        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::ADD_PARTY_RELATIONSHIP,
            new AddPartyRelationship(
                partyRelationshipId: $id,
                from: new PartyRole(PartyId::random(), new Role(new Subsidiary())),
                to: new PartyRole(PartyId::random(), new Role(new HeadOffice())),
                name: RelationshipName::of('subsidiary-of'),
                validity: Validity::from(new \DateTimeImmutable('2026-04-01')),
                addedAt: new \DateTimeImmutable(self::FIXED_TIME),
            ),
        );
        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::INVALIDATE_PARTY_RELATIONSHIP,
            new InvalidatePartyRelationship(partyRelationshipId: $id, validTo: $firstInvalidation, invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        );
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::INVALIDATE_PARTY_RELATIONSHIP,
            new InvalidatePartyRelationship(partyRelationshipId: $id, validTo: $secondInvalidation, invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        );

        self::assertCount(0, PrivateEvents::recordedBy($ecotone));
    }

    #[Test]
    public function should_shrink_validity_when_invalidating_earlier_than_previous_invalidation(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $id = PartyRelationshipId::random();
        $from = new PartyRole(PartyId::random(), new Role(new Subsidiary()));
        $to = new PartyRole(PartyId::random(), new Role(new HeadOffice()));
        $name = RelationshipName::of('subsidiary-of');
        $validFrom = new \DateTimeImmutable('2026-04-01');
        $laterInvalidation = new \DateTimeImmutable('2026-04-18 10:00:00');
        $earlierInvalidation = new \DateTimeImmutable('2026-04-16 10:00:00');

        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::ADD_PARTY_RELATIONSHIP,
            new AddPartyRelationship(
                partyRelationshipId: $id,
                from: $from,
                to: $to,
                name: $name,
                validity: Validity::from($validFrom),
                addedAt: new \DateTimeImmutable(self::FIXED_TIME),
            ),
        );
        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::INVALIDATE_PARTY_RELATIONSHIP,
            new InvalidatePartyRelationship(partyRelationshipId: $id, validTo: $laterInvalidation, invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        );
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::INVALIDATE_PARTY_RELATIONSHIP,
            new InvalidatePartyRelationship(partyRelationshipId: $id, validTo: $earlierInvalidation, invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        );

        self::assertEquals(
            [
                new PartyRelationshipInvalidated(
                    partyRelationshipId: $id,
                    name: $name,
                    from: $from,
                    to: $to,
                    validTo: $earlierInvalidation,
                    invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME),
                ),
            ],
            PrivateEvents::recordedBy($ecotone),
        );
        self::assertTrue(
            $ecotone->getAggregate(PartyRelationship::class, $id)
                ->validity()
                ->equals(new Validity($validFrom, $earlierInvalidation)),
        );
    }

    #[Test]
    public function should_keep_relationship_valid_until_its_business_end_not_until_the_operation_date(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $id = PartyRelationshipId::random();
        $validFrom = new \DateTimeImmutable('2026-04-01');
        $validTo = new \DateTimeImmutable('2026-12-31'); // announced in advance

        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::ADD_PARTY_RELATIONSHIP,
            new AddPartyRelationship(
                partyRelationshipId: $id,
                from: new PartyRole(PartyId::random(), new Role(new Subsidiary())),
                to: new PartyRole(PartyId::random(), new Role(new HeadOffice())),
                name: RelationshipName::of('subsidiary-of'),
                validity: Validity::from($validFrom),
                addedAt: new \DateTimeImmutable(self::FIXED_TIME),
            ),
        );
        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::INVALIDATE_PARTY_RELATIONSHIP,
            new InvalidatePartyRelationship(partyRelationshipId: $id, validTo: $validTo, invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        );

        $validity = $ecotone->getAggregate(PartyRelationship::class, $id)->validity();
        self::assertTrue($validity->equals(new Validity($validFrom, $validTo)));
        self::assertTrue($validity->isValidAt(new \DateTimeImmutable('2026-06-01')), 'still valid after the operation date');
        self::assertFalse($validity->isValidAt(new \DateTimeImmutable('2027-01-01')));
    }

    #[Test]
    public function should_end_a_relationship_at_its_start_when_invalidating_before_it(): void
    {
        $ecotone = $this->bootstrapEcotone();
        $id = PartyRelationshipId::random();
        $validFrom = new \DateTimeImmutable('2026-04-01');
        $beforeStart = new \DateTimeImmutable('2026-03-15');

        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::ADD_PARTY_RELATIONSHIP,
            new AddPartyRelationship(
                partyRelationshipId: $id,
                from: new PartyRole(PartyId::random(), new Role(new Subsidiary())),
                to: new PartyRole(PartyId::random(), new Role(new HeadOffice())),
                name: RelationshipName::of('subsidiary-of'),
                validity: Validity::from($validFrom),
                addedAt: new \DateTimeImmutable(self::FIXED_TIME),
            ),
        );
        $ecotone->discardRecordedMessages();

        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::INVALIDATE_PARTY_RELATIONSHIP,
            new InvalidatePartyRelationship(partyRelationshipId: $id, validTo: $beforeStart, invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        );

        self::assertEquals([$validFrom], array_map(static fn(PartyRelationshipInvalidated $event): \DateTimeImmutable => $event->validTo, PrivateEvents::recordedBy($ecotone)), 'it was never valid');
        self::assertTrue(
            $ecotone->getAggregate(PartyRelationship::class, $id)
                ->validity()
                ->equals(new Validity($validFrom, $validFrom)),
        );

        $ecotone->sendCommandWithRoutingKey(
            PartyRelationshipGateway::INVALIDATE_PARTY_RELATIONSHIP,
            new InvalidatePartyRelationship(partyRelationshipId: $id, validTo: $beforeStart, invalidatedAt: new \DateTimeImmutable(self::FIXED_TIME)),
        );
        self::assertSame([], PrivateEvents::recordedBy($ecotone), 'ended at its start already');
    }

    private function bootstrapEcotone(?PartyRelationshipDefiningPolicy $policy = null): FlowTestSupport
    {
        return FlowTestSupportMother::createBuilder()
            ->withClassesToResolve([
                PartyRelationship::class,
            ])
            ->withAddedNamespaces([
                'ArchIM\Party\Infrastructure\Converter',
            ])
            ->withContainer([
                ...PartyServices::all(),
                PartyRelationshipDefiningPolicy::class => $policy ?? new AlwaysAllowPartyRelationshipDefiningPolicy(),
            ])
            ->withInMemoryEventSourcedRepository()
            ->build()
        ;
    }
}
