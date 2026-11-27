<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Product\Event\ProductPartyLinkAdded;
use ByDomain\ArchIM\Product\Event\ProductPartyLinkInvalidated;
use ByDomain\ArchIM\Product\Fixtures\Definitions;
use ByDomain\ArchIM\Product\Fixtures\InMemoryProductPartyLinkGraph;
use ByDomain\ArchIM\Product\PartyLink\Policy\LimitOfPartiesInRole;
use ByDomain\ArchIM\Product\PartyLink\Policy\ProductPartyLinkPolicies;
use ByDomain\ArchIM\Product\PartyLink\Policy\RoleVocabulary;
use ByDomain\ArchIM\Product\PartyLink\ProductPartyRole;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\AddProductPartyLink;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\DefineDraft;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\InvalidateProductPartyLink;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\PublishVersion;
use ByDomain\ArchIM\Product\PublishedLanguage\Exception\ProductPartyLinkNotAllowed;
use ByDomain\ArchIM\Product\PublishedLanguage\PartyId;
use ByDomain\ArchIM\Product\PublishedLanguage\ProductPartyLinkId;
use ByDomain\ArchIM\Product\PublishedLanguage\PublicEvent\ProductPartyLinkAdded as PublicProductPartyLinkAdded;
use ByDomain\ArchIM\Validity;
use Ecotone\Lite\Test\FlowTestSupport;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProductPartyLinkTest extends TestCase
{
    private const string AT = '2026-11-10T09:00:00+00:00';
    private const string PUBLISHED_FROM = '2026-12-01T00:00:00+00:00';

    #[Test]
    public function should_link_a_known_party_to_a_published_product_and_publish_it(): void
    {
        $parties = new InMemoryProductPartyLinkGraph();
        $parties->know($inkWorks = PartyId::random());
        $ecotone = ProductTestSupport::bootstrap(linkGraph: $parties);
        $refill = self::published($ecotone);
        $id = ProductPartyLinkId::random();

        ProductTestSupport::partyLinks($ecotone)->add(new AddProductPartyLink($id, $refill, ProductPartyRole::manufacturer(), $inkWorks, self::date(self::AT), Validity::from(self::date(self::PUBLISHED_FROM))));

        $recorded = $ecotone->getRecordedEvents();
        self::assertEquals(
            [new ProductPartyLinkAdded($id, $refill, ProductPartyRole::manufacturer(), $inkWorks, Validity::from(self::date(self::PUBLISHED_FROM)), self::date(self::AT))],
            self::ofClass($recorded, ProductPartyLinkAdded::class),
        );
        $published = self::ofClass($recorded, PublicProductPartyLinkAdded::class)[0];
        self::assertSame([(string) $id, 'manufacturer', (string) $inkWorks, null], [$published->id, $published->role, $published->party, $published->validTo]);
        self::assertEquals(self::date(self::PUBLISHED_FROM), $published->validFrom);
    }

    #[Test]
    public function should_reject_a_party_product_does_not_know_yet(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        $refill = self::published($ecotone);
        $unknown = PartyId::random();

        $this->expectException(ProductPartyLinkNotAllowed::class);
        $this->expectExceptionMessage(\sprintf('Party %s is not known', $unknown));
        ProductTestSupport::partyLinks($ecotone)->add(new AddProductPartyLink(ProductPartyLinkId::random(), $refill, ProductPartyRole::manufacturer(), $unknown, self::date(self::AT)));
    }

    #[Test]
    public function should_not_check_the_role_against_the_roles_of_the_party(): void
    {
        $parties = new InMemoryProductPartyLinkGraph();
        $parties->know($party = PartyId::random());
        $ecotone = ProductTestSupport::bootstrap(linkGraph: $parties);
        $refill = self::published($ecotone);

        ProductTestSupport::partyLinks($ecotone)->add(new AddProductPartyLink(ProductPartyLinkId::random(), $refill, ProductPartyRole::of('responsible-person'), $party, self::date(self::AT)));

        self::assertCount(1, self::recorded($ecotone, ProductPartyLinkAdded::class), 'any role of the vocabulary, whatever roles the party plays in Party');
    }

    #[Test]
    public function should_reject_a_link_to_a_product_that_is_only_drafted(): void
    {
        $parties = new InMemoryProductPartyLinkGraph();
        $parties->know($party = PartyId::random());
        $ecotone = ProductTestSupport::bootstrap(linkGraph: $parties);
        $draft = Definitions::pen();
        ProductTestSupport::definitions($ecotone)->defineDraft(new DefineDraft($draft, self::date(self::AT)));

        $this->expectException(ProductPartyLinkNotAllowed::class);
        $this->expectExceptionMessage('has no definition published during the link');
        ProductTestSupport::partyLinks($ecotone)->add(new AddProductPartyLink(ProductPartyLinkId::random(), $draft->id(), ProductPartyRole::manufacturer(), $party, self::date(self::AT)));
    }

    #[Test]
    public function should_not_link_the_same_party_in_the_same_role_twice_for_overlapping_periods(): void
    {
        $parties = new InMemoryProductPartyLinkGraph();
        $parties->know($party = PartyId::random());
        $ecotone = ProductTestSupport::bootstrap(linkGraph: $parties);
        $refill = self::published($ecotone);
        $links = ProductTestSupport::partyLinks($ecotone);
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $refill, ProductPartyRole::manufacturer(), $party, self::date(self::AT), Validity::between(self::date('2026-12-01T00:00:00+00:00'), self::date('2027-06-30T23:59:59+00:00'))));
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $refill, ProductPartyRole::of('importer'), $party, self::date(self::AT)));
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $refill, ProductPartyRole::manufacturer(), $party, self::date(self::AT), Validity::from(self::date('2027-07-01T00:00:00+00:00'))));

        $this->expectException(ProductPartyLinkNotAllowed::class);
        $this->expectExceptionMessage('already the manufacturer');
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $refill, ProductPartyRole::manufacturer(), $party, self::date(self::AT), Validity::between(self::date('2027-06-30T00:00:00+00:00'), self::date('2027-06-30T12:00:00+00:00'))));
    }

    #[Test]
    public function should_apply_the_customer_rules_next_to_the_defaults(): void
    {
        $parties = new InMemoryProductPartyLinkGraph();
        $parties->know($first = PartyId::random(), $second = PartyId::random());
        $ecotone = ProductTestSupport::bootstrap(
            linkPolicy: ProductPartyLinkPolicies::defaults(
                new RoleVocabulary(ProductPartyRole::manufacturer(), ProductPartyRole::of(ProductPartyRole::BRAND_OWNER)),
                new LimitOfPartiesInRole(ProductPartyRole::of(ProductPartyRole::BRAND_OWNER), 1),
            ),
            linkGraph: $parties,
        );
        $pen = self::published($ecotone);
        $links = ProductTestSupport::partyLinks($ecotone);
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $pen, ProductPartyRole::of('brand-owner'), $first, self::date(self::AT)));
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $pen, ProductPartyRole::manufacturer(), $first, self::date(self::AT)));
        $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $pen, ProductPartyRole::manufacturer(), $second, self::date(self::AT)));

        foreach ([['importer', 'not in the vocabulary'], ['brand-owner', 'already has 1 brand-owner']] as [$role, $reason]) {
            try {
                $links->add(new AddProductPartyLink(ProductPartyLinkId::random(), $pen, ProductPartyRole::of($role), $second, self::date(self::AT)));
                self::fail('Rejected: ' . $reason);
            } catch (ProductPartyLinkNotAllowed $exception) {
                self::assertStringContainsString($reason, $exception->getMessage());
            }
        }
    }

    #[Test]
    public function should_only_shorten_a_link_when_invalidating_it(): void
    {
        $parties = new InMemoryProductPartyLinkGraph();
        $parties->know($party = PartyId::random());
        $ecotone = ProductTestSupport::bootstrap(linkGraph: $parties);
        $refill = self::published($ecotone);
        $id = ProductPartyLinkId::random();
        $links = ProductTestSupport::partyLinks($ecotone);
        $links->add(new AddProductPartyLink($id, $refill, ProductPartyRole::manufacturer(), $party, self::date(self::AT), Validity::between(self::date(self::PUBLISHED_FROM), self::date('2027-12-31T23:59:59+00:00'))));

        $links->invalidate(new InvalidateProductPartyLink($id, self::date('2027-06-30T23:59:59+00:00'), self::date(self::AT)));
        $links->invalidate(new InvalidateProductPartyLink($id, self::date('2027-09-30T23:59:59+00:00'), self::date(self::AT)));
        $links->invalidate(new InvalidateProductPartyLink($id, self::date('2026-01-01T00:00:00+00:00'), self::date(self::AT)));

        self::assertEquals(
            [new ProductPartyLinkInvalidated($id, $refill, ProductPartyRole::manufacturer(), $party, self::date('2027-06-30T23:59:59+00:00'), self::date(self::AT))],
            self::recorded($ecotone, ProductPartyLinkInvalidated::class),
            'a later end or one before the start changes nothing',
        );
    }

    #[Test]
    public function should_accept_only_lower_case_role_names_with_hyphens(): void
    {
        self::assertSame('brand-owner', ProductPartyRole::of('brand-owner')->name);

        foreach (['Manufacturer', 'brand owner', '-importer', 'importer-', ''] as $bad) {
            try {
                ProductPartyRole::of($bad);
                self::fail('Rejected: "' . $bad . '"');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private static function published(FlowTestSupport $ecotone): ProductIdentifier
    {
        $definition = Definitions::pen();
        ProductTestSupport::definitions($ecotone)->defineDraft(new DefineDraft($definition, self::date(self::AT)));
        ProductTestSupport::definitions($ecotone)->publishVersion(new PublishVersion($definition->id(), self::date(self::PUBLISHED_FROM), self::date(self::AT)));

        return $definition->id();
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
        return self::ofClass($ecotone->getRecordedEvents(), $class);
    }

    /**
     * @template T of object
     *
     * @param list<object>    $events
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private static function ofClass(array $events, string $class): array
    {
        return array_values(array_filter($events, static fn(object $event): bool => $event instanceof $class));
    }

    private static function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
