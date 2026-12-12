<?php

declare(strict_types=1);

namespace ArchIM\Product;

use ArchIM\Product\Event\ProductRelationshipAdded;
use ArchIM\Product\Event\ProductRelationshipInvalidated;
use ArchIM\Product\Fixtures\Definitions;
use ArchIM\Product\Infrastructure\Config\ProductConfig;
use ArchIM\Product\PublishedLanguage\Command\AddProductRelationship;
use ArchIM\Product\PublishedLanguage\Command\DefineDraft;
use ArchIM\Product\PublishedLanguage\Command\InvalidateProductRelationship;
use ArchIM\Product\PublishedLanguage\Command\PublishVersion;
use ArchIM\Product\PublishedLanguage\Command\WithdrawDefinition;
use ArchIM\Product\PublishedLanguage\Exception\ProductRelationshipNotAllowed;
use ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ArchIM\Product\PublishedLanguage\PublicEvent;
use ArchIM\Product\Relationship\Policy\LimitOfRelationships;
use ArchIM\Product\Relationship\Policy\ProductRelationshipPolicies;
use ArchIM\Product\Relationship\ProductRelationshipType;
use ArchIM\Quantity\Quantity;
use ArchIM\Quantity\Unit;
use ArchIM\Validity;
use Ecotone\Lite\Test\FlowTestSupport;
use Ecotone\Messaging\Endpoint\ExecutionPollingMetadata;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProductRelationshipTest extends TestCase
{
    private const string AT = '2026-11-10T09:00:00+00:00';
    private const string PUBLISHED_FROM = '2026-12-01T00:00:00+00:00';

    #[Test]
    public function should_relate_two_published_products(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        [$pen, $refill] = self::published($ecotone, 2);
        $id = ProductRelationshipId::random();

        ProductTestSupport::relationships($ecotone)->add(new AddProductRelationship($id, $pen, ProductRelationshipType::CONSISTS_OF, $refill, self::date(self::AT), self::pieces(1)));

        self::assertEquals([new ProductRelationshipAdded($id, $pen, $refill, ProductRelationshipType::CONSISTS_OF, self::pieces(1), Validity::always(), self::date(self::AT))], self::recorded($ecotone, ProductRelationshipAdded::class));
    }

    /** @return iterable<string, array{ProductRelationshipType, ?Quantity, string}> */
    public static function badly_quantified_provider(): iterable
    {
        yield 'composition without a quantity' => [ProductRelationshipType::CONSISTS_OF, null, 'CONSISTS_OF needs the quantity of the component'];
        yield 'composition with no component' => [ProductRelationshipType::CONSISTS_OF, Quantity::of(0, Unit::pieces()), 'The quantity of a component must be positive'];
        yield 'composition with a sign' => [ProductRelationshipType::CONSISTS_OF, Quantity::of('+1', Unit::pieces()), 'The quantity of a component is a decimal number such as 2.5, not "+1"'];
        yield 'composition without a whole part' => [ProductRelationshipType::CONSISTS_OF, Quantity::of('.5', Unit::pieces()), 'The quantity of a component is a decimal number such as 2.5, not ".5"'];
        yield 'replacement with a quantity' => [ProductRelationshipType::REPLACED_BY, Quantity::of(1, Unit::pieces()), 'REPLACED_BY has no quantity'];
    }

    #[Test]
    #[DataProvider('badly_quantified_provider')]
    public function should_require_a_positive_quantity_for_a_composition_only(ProductRelationshipType $type, ?Quantity $quantity, string $reason): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        [$a, $b] = self::published($ecotone, 2);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);
        ProductTestSupport::relationships($ecotone)->add(new AddProductRelationship(ProductRelationshipId::random(), $a, $type, $b, self::date(self::AT), $quantity));
    }

    #[Test]
    public function should_not_relate_a_product_to_itself(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        [$pen] = self::published($ecotone, 1);

        $this->expectException(ProductRelationshipNotAllowed::class);
        $this->expectExceptionMessage('cannot be related to itself');
        ProductTestSupport::relationships($ecotone)->add(new AddProductRelationship(ProductRelationshipId::random(), $pen, ProductRelationshipType::COMPLEMENTED_BY, $pen, self::date(self::AT)));
    }

    #[Test]
    public function should_not_relate_a_product_that_is_only_drafted(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        [$pen] = self::published($ecotone, 1);
        $draft = Definitions::pen();
        ProductTestSupport::definitions($ecotone)->defineDraft(new DefineDraft($draft, self::date(self::AT)));

        $this->expectException(ProductRelationshipNotAllowed::class);
        $this->expectExceptionMessage('has no definition published during the relationship');
        ProductTestSupport::relationships($ecotone)->add(new AddProductRelationship(ProductRelationshipId::random(), $pen, ProductRelationshipType::ACCESSORY_FOR, $draft->id(), self::date(self::AT)));
    }

    #[Test]
    public function should_relate_products_only_for_a_time_they_are_published(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        [$pen, $refill] = self::published($ecotone, 2);
        ProductTestSupport::definitions($ecotone)->withdraw(new WithdrawDefinition($refill, self::date('2027-06-01T00:00:00+00:00'), self::date(self::AT)));
        $relationships = ProductTestSupport::relationships($ecotone);

        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $refill, ProductRelationshipType::SPARE_PART_FOR, $pen, self::date(self::AT)));
        foreach ([
            'before the first version' => Validity::until(self::date('2026-11-30T23:59:59+00:00')),
            'from the withdrawal on' => Validity::from(self::date('2027-06-01T00:00:00+00:00')),
        ] as $case => $validity) {
            try {
                $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $pen, ProductRelationshipType::COMPLEMENTED_BY, $refill, self::date(self::AT), validity: $validity));
                self::fail($case);
            } catch (ProductRelationshipNotAllowed) {
            }
        }

        self::assertCount(1, self::recorded($ecotone, ProductRelationshipAdded::class), 'a definition withdrawn from a future date takes relationships starting before then');
    }

    #[Test]
    public function should_not_close_a_cycle_of_compositions_across_levels(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        [$pen, $barrel, $clip] = self::published($ecotone, 3);
        $relationships = ProductTestSupport::relationships($ecotone);
        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $pen, ProductRelationshipType::CONSISTS_OF, $barrel, self::date(self::AT), self::pieces(1)));
        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $barrel, ProductRelationshipType::CONSISTS_OF, $clip, self::date(self::AT), self::pieces(1)));

        $this->expectException(ProductRelationshipNotAllowed::class);
        $this->expectExceptionMessage('would close a cycle');
        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $clip, ProductRelationshipType::CONSISTS_OF, $pen, self::date(self::AT), self::pieces(1)));
    }

    #[Test]
    public function should_allow_a_cycle_where_the_type_does_not_forbid_it_and_a_chain_that_does_not_overlap_in_time(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        [$a, $b] = self::published($ecotone, 2);
        $relationships = ProductTestSupport::relationships($ecotone);
        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $a, ProductRelationshipType::COMPLEMENTED_BY, $b, self::date(self::AT)));
        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $b, ProductRelationshipType::COMPLEMENTED_BY, $a, self::date(self::AT)));
        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $a, ProductRelationshipType::REPLACED_BY, $b, self::date(self::AT), validity: Validity::until(self::date('2027-01-01T00:00:00+00:00'))));

        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $b, ProductRelationshipType::REPLACED_BY, $a, self::date(self::AT), validity: Validity::from(self::date('2027-01-02T00:00:00+00:00'))));

        self::assertCount(4, self::recorded($ecotone, ProductRelationshipAdded::class));
    }

    #[Test]
    public function should_not_define_the_same_relationship_twice_for_overlapping_periods_even_from_the_other_side_when_symmetric(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        [$adapter, $stroller] = self::published($ecotone, 2);
        $relationships = ProductTestSupport::relationships($ecotone);
        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $adapter, ProductRelationshipType::COMPATIBLE_WITH, $stroller, self::date(self::AT)));

        $this->expectException(ProductRelationshipNotAllowed::class);
        $this->expectExceptionMessage('already defined for an overlapping period');
        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $stroller, ProductRelationshipType::COMPATIBLE_WITH, $adapter, self::date(self::AT)));
    }

    #[Test]
    public function should_apply_the_customer_rules_configured_next_to_the_defaults(): void
    {
        $ecotone = ProductTestSupport::bootstrap(ProductRelationshipPolicies::defaults(new LimitOfRelationships(ProductRelationshipType::COMPLEMENTED_BY, 1)));
        [$pen, $ink, $case] = self::published($ecotone, 3);
        $relationships = ProductTestSupport::relationships($ecotone);
        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $pen, ProductRelationshipType::COMPLEMENTED_BY, $ink, self::date(self::AT)));

        $this->expectException(ProductRelationshipNotAllowed::class);
        $this->expectExceptionMessage('already has 1 COMPLEMENTED_BY');
        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $pen, ProductRelationshipType::COMPLEMENTED_BY, $case, self::date(self::AT)));
    }

    #[Test]
    public function should_only_shorten_a_relationship_when_invalidated(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        [$a, $b] = self::published($ecotone, 2);
        $id = ProductRelationshipId::random();
        $relationships = ProductTestSupport::relationships($ecotone);
        $relationships->add(new AddProductRelationship($id, $a, ProductRelationshipType::SUBSTITUTED_BY, $b, self::date(self::AT), validity: Validity::between(self::date('2027-01-01T00:00:00+00:00'), self::date('2027-12-31T00:00:00+00:00'))));

        $relationships->invalidate(new InvalidateProductRelationship($id, self::date('2026-12-31T00:00:00+00:00'), self::date(self::AT)));
        $relationships->invalidate(new InvalidateProductRelationship($id, self::date('2028-01-01T00:00:00+00:00'), self::date(self::AT)));
        $relationships->invalidate(new InvalidateProductRelationship($id, self::date('2027-06-30T00:00:00+00:00'), self::date(self::AT)));
        $relationships->invalidate(new InvalidateProductRelationship($id, self::date('2027-06-30T00:00:00+00:00'), self::date(self::AT)));

        self::assertEquals(
            [new ProductRelationshipInvalidated($id, $a, $b, ProductRelationshipType::SUBSTITUTED_BY, self::date('2027-06-30T00:00:00+00:00'), self::date(self::AT))],
            self::recorded($ecotone, ProductRelationshipInvalidated::class),
            'before its start, not before its end and repeated: nothing changes',
        );
    }

    #[Test]
    public function should_publish_the_period_of_a_bounded_relationship_and_no_bounds_of_an_open_one(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        [$a, $b] = self::published($ecotone, 2);
        $relationships = ProductTestSupport::relationships($ecotone);
        $ecotone->getRecordedEvents();

        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $a, ProductRelationshipType::SUBSTITUTED_BY, $b, self::date(self::AT), validity: Validity::between(self::date('2027-01-01T00:00:00+00:00'), self::date('2027-12-31T00:00:00+00:00'))));
        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $a, ProductRelationshipType::ACCESSORY_FOR, $b, self::date(self::AT)));

        self::assertSame(
            [['2027-01-01T00:00:00+00:00', '2027-12-31T00:00:00+00:00'], [null, null]],
            array_map(
                static fn(PublicEvent\ProductRelationshipAdded $event): array => [$event->validFrom?->format(\DATE_ATOM), $event->validTo?->format(\DATE_ATOM)],
                self::recorded($ecotone, PublicEvent\ProductRelationshipAdded::class),
            ),
        );
    }

    #[Test]
    public function should_invalidate_a_relationship_from_its_first_instant(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        [$a, $b] = self::published($ecotone, 2);
        $id = ProductRelationshipId::random();
        $relationships = ProductTestSupport::relationships($ecotone);
        $relationships->add(new AddProductRelationship($id, $a, ProductRelationshipType::SUBSTITUTED_BY, $b, self::date(self::AT), validity: Validity::between(self::date('2027-01-01T00:00:00+00:00'), self::date('2027-12-31T00:00:00+00:00'))));

        $relationships->invalidate(new InvalidateProductRelationship($id, self::date('2027-01-01T00:00:00+00:00'), self::date(self::AT)));

        self::assertCount(1, self::recorded($ecotone, ProductRelationshipInvalidated::class), 'a relationship of one instant');
    }

    #[Test]
    public function should_not_relate_a_drafted_product_to_a_published_one(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        [$pen] = self::published($ecotone, 1);
        $draft = Definitions::pen();
        ProductTestSupport::definitions($ecotone)->defineDraft(new DefineDraft($draft, self::date(self::AT)));

        $this->expectException(ProductRelationshipNotAllowed::class);
        $this->expectExceptionMessage(\sprintf('Product %s has no definition published during the relationship', $draft->id()));
        ProductTestSupport::relationships($ecotone)->add(new AddProductRelationship(ProductRelationshipId::random(), $draft->id(), ProductRelationshipType::ACCESSORY_FOR, $pen, self::date(self::AT)));
    }

    #[Test]
    public function should_limit_relationships_to_at_least_one(): void
    {
        self::assertInstanceOf(LimitOfRelationships::class, new LimitOfRelationships(ProductRelationshipType::COMPLEMENTED_BY, 1));

        $this->expectExceptionMessage('The limit must be at least 1');
        new LimitOfRelationships(ProductRelationshipType::COMPLEMENTED_BY, 0);
    }

    #[Test]
    public function should_end_the_relationships_of_a_withdrawn_definition_just_before_the_withdrawal_asynchronously(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        [$pen, $refill, $case] = self::published($ecotone, 3);
        $relationships = ProductTestSupport::relationships($ecotone);
        $relationships->add(new AddProductRelationship($composition = ProductRelationshipId::random(), $pen, ProductRelationshipType::CONSISTS_OF, $refill, self::date(self::AT), self::pieces(1)));
        $relationships->add(new AddProductRelationship($spare = ProductRelationshipId::random(), $refill, ProductRelationshipType::SPARE_PART_FOR, $pen, self::date(self::AT)));
        $relationships->add(new AddProductRelationship(ProductRelationshipId::random(), $case, ProductRelationshipType::ACCESSORY_FOR, $refill, self::date(self::AT)));
        $ecotone->getRecordedEvents();
        $withdrawnFrom = self::date('2027-03-01T00:00:00+00:00');

        ProductTestSupport::definitions($ecotone)->withdraw(new WithdrawDefinition($pen, $withdrawnFrom, self::date(self::AT)));
        self::assertSame([], self::recorded($ecotone, ProductRelationshipInvalidated::class), 'not in the withdrawal transaction');
        $ecotone->run(ProductConfig::HOUSEKEEPING, ExecutionPollingMetadata::createWithTestingSetup(amountOfMessagesToHandle: 10));

        $invalidated = self::recorded($ecotone, ProductRelationshipInvalidated::class);
        self::assertEqualsCanonicalizing([(string) $composition, (string) $spare], array_map(static fn(ProductRelationshipInvalidated $event): string => (string) $event->relationshipId, $invalidated));
        self::assertEquals(self::date('2027-02-28T23:59:59.999999+00:00'), $invalidated[0]->validTo);
    }

    /** @return list<ProductIdentifier> */
    private static function published(FlowTestSupport $ecotone, int $count): array
    {
        $ids = [];
        for ($i = 0; $i < $count; ++$i) {
            $definition = Definitions::pen();
            ProductTestSupport::definitions($ecotone)->defineDraft(new DefineDraft($definition, self::date(self::AT)));
            ProductTestSupport::definitions($ecotone)->publishVersion(new PublishVersion($definition->id(), self::date(self::PUBLISHED_FROM), self::date(self::AT)));
            $ids[] = $definition->id();
        }

        return $ids;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private static function recorded(FlowTestSupport $ecotone, string $class): array
    {
        return array_values(array_filter($ecotone->getRecordedEvents(), static fn(object $event): bool => $event instanceof $class));
    }

    private static function pieces(int $amount): Quantity
    {
        return Quantity::of($amount, Unit::pieces());
    }

    private static function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
