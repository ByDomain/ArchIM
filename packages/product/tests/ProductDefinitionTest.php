<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product;

use ByDomain\ArchIM\Product\Event\DefinitionWithdrawn;
use ByDomain\ArchIM\Product\Event\DraftDefined;
use ByDomain\ArchIM\Product\Event\DraftDiscarded;
use ByDomain\ArchIM\Product\Event\VersionPublished;
use ByDomain\ArchIM\Product\Fixtures\Definitions;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\DefineDraft;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\DiscardDraft;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\PublishVersion;
use ByDomain\ArchIM\Product\PublishedLanguage\Command\WithdrawDefinition;
use ByDomain\ArchIM\Product\PublishedLanguage\Exception\DefinitionException;
use ByDomain\ArchIM\Product\PublishedLanguage\PublicEvent\PackageTypeVersionPublished;
use ByDomain\ArchIM\Product\PublishedLanguage\PublicEvent\ProductTypeVersionPublished;
use ByDomain\ArchIM\Product\PublishedLanguage\PublicEvent\ProductTypeWithdrawn;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProductDefinitionTest extends TestCase
{
    private const string DRAFTED_AT = '2026-11-02T09:00:00+00:00';
    private const string PUBLISHED_AT = '2026-11-03T09:00:00+00:00';
    private const string VALID_FROM = '2026-12-01T00:00:00+00:00';
    private const string NEXT_VALID_FROM = '2027-03-01T00:00:00+00:00';

    #[Test]
    public function should_keep_the_draft_until_it_is_published_as_the_first_version(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        $pen = Definitions::pen();
        $definitions = ProductTestSupport::definitions($ecotone);

        $definitions->defineDraft(new DefineDraft($pen, self::date(self::DRAFTED_AT)));
        self::assertEquals($pen, $definitions->draftOf($pen->id()));

        $definitions->publishVersion(new PublishVersion($pen->id(), self::date(self::VALID_FROM), self::date(self::PUBLISHED_AT)));

        self::assertNull($definitions->draftOf($pen->id()));
        self::assertEquals(
            [new DraftDefined($pen->id(), $pen, self::date(self::DRAFTED_AT)), new VersionPublished($pen->id(), 1, $pen, self::date(self::VALID_FROM), self::date(self::PUBLISHED_AT))],
            self::privateEvents($ecotone->getRecordedEvents()),
        );
    }

    #[Test]
    public function should_publish_the_whole_definition_of_a_version_and_not_the_drafts(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        $pen = Definitions::pen();
        $definitions = ProductTestSupport::definitions($ecotone);
        $definitions->defineDraft(new DefineDraft($pen, self::date(self::DRAFTED_AT)));
        $definitions->publishVersion(new PublishVersion($pen->id(), self::date(self::VALID_FROM), self::date(self::PUBLISHED_AT)));

        $published = self::publicEvents($ecotone->getRecordedEvents());

        self::assertCount(1, $published);
        self::assertInstanceOf(ProductTypeVersionPublished::class, $published[0]);
        self::assertSame((string) $pen->id(), $published[0]->id);
        self::assertSame(1, $published[0]->versionNumber);
        self::assertEquals(self::date(self::VALID_FROM), $published[0]->validFrom);
        self::assertSame('Pen P-100', $published[0]->definition['name']);
    }

    #[Test]
    public function should_number_versions_and_require_each_to_start_after_the_previous_one(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        $pen = Definitions::pen();
        $definitions = ProductTestSupport::definitions($ecotone);
        $definitions->defineDraft(new DefineDraft($pen, self::date(self::DRAFTED_AT)));
        $definitions->publishVersion(new PublishVersion($pen->id(), self::date(self::VALID_FROM), self::date(self::PUBLISHED_AT)));
        $renamed = Definitions::pen($pen->id(), 'Pen P-100 Pro');
        $definitions->defineDraft(new DefineDraft($renamed, self::date(self::PUBLISHED_AT)));

        try {
            $definitions->publishVersion(new PublishVersion($pen->id(), self::date(self::VALID_FROM), self::date(self::PUBLISHED_AT)));
            self::fail('A version starting with the previous one would change it');
        } catch (DefinitionException) {
        }
        $definitions->publishVersion(new PublishVersion($pen->id(), self::date(self::NEXT_VALID_FROM), self::date(self::PUBLISHED_AT)));

        self::assertEquals(new VersionPublished($pen->id(), 2, $renamed, self::date(self::NEXT_VALID_FROM), self::date(self::PUBLISHED_AT)), self::privateEvents($ecotone->getRecordedEvents())[3]);
    }

    #[Test]
    public function should_replace_and_discard_a_draft(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        $pen = Definitions::pen();
        $definitions = ProductTestSupport::definitions($ecotone);
        $definitions->defineDraft(new DefineDraft($pen, self::date(self::DRAFTED_AT)));
        $definitions->defineDraft(new DefineDraft($renamed = Definitions::pen($pen->id(), 'Pen P-200'), self::date(self::DRAFTED_AT)));
        self::assertEquals($renamed, $definitions->draftOf($pen->id()));

        $definitions->discardDraft(new DiscardDraft($pen->id(), self::date(self::PUBLISHED_AT)));

        self::assertNull($definitions->draftOf($pen->id()));
        self::assertEquals(new DraftDiscarded($pen->id(), self::date(self::PUBLISHED_AT)), self::privateEvents($ecotone->getRecordedEvents())[2]);
        $this->expectExceptionObject(DefinitionException::noDraft($pen->id()));
        $definitions->publishVersion(new PublishVersion($pen->id(), self::date(self::VALID_FROM), self::date(self::PUBLISHED_AT)));
    }

    #[Test]
    public function should_not_turn_a_product_type_into_a_package_type(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        $pen = Definitions::pen();
        $definitions = ProductTestSupport::definitions($ecotone);
        $definitions->defineDraft(new DefineDraft($pen, self::date(self::DRAFTED_AT)));

        $this->expectExceptionObject(DefinitionException::kindChanged($pen->id(), ProductKind::PRODUCT_TYPE));
        $definitions->defineDraft(new DefineDraft(Definitions::laptopBundle($pen->id()), self::date(self::DRAFTED_AT)));
    }

    #[Test]
    public function should_publish_a_package_type_as_a_package_type(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        $bundle = Definitions::laptopBundle();
        $definitions = ProductTestSupport::definitions($ecotone);
        $definitions->defineDraft(new DefineDraft($bundle, self::date(self::DRAFTED_AT)));
        $definitions->publishVersion(new PublishVersion($bundle->id(), self::date(self::VALID_FROM), self::date(self::PUBLISHED_AT)));

        self::assertInstanceOf(PackageTypeVersionPublished::class, self::publicEvents($ecotone->getRecordedEvents())[0]);
    }

    #[Test]
    public function should_withdraw_a_published_definition_for_good(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        $pen = Definitions::pen();
        $definitions = ProductTestSupport::definitions($ecotone);
        $definitions->defineDraft(new DefineDraft($pen, self::date(self::DRAFTED_AT)));
        $definitions->publishVersion(new PublishVersion($pen->id(), self::date(self::VALID_FROM), self::date(self::PUBLISHED_AT)));
        $definitions->defineDraft(new DefineDraft($pen, self::date(self::PUBLISHED_AT)));

        $definitions->withdraw(new WithdrawDefinition($pen->id(), self::date(self::NEXT_VALID_FROM), self::date(self::PUBLISHED_AT)));

        $recorded = $ecotone->getRecordedEvents();
        self::assertEquals(new DefinitionWithdrawn($pen->id(), ProductKind::PRODUCT_TYPE, self::date(self::NEXT_VALID_FROM), self::date(self::PUBLISHED_AT)), self::privateEvents($recorded)[3]);
        self::assertEquals(new ProductTypeWithdrawn((string) $pen->id(), 4, self::date(self::NEXT_VALID_FROM)), self::publicEvents($recorded)[1]);
        self::assertNull($definitions->draftOf($pen->id()), 'a withdrawal drops the draft');
        $this->expectExceptionObject(DefinitionException::withdrawn($pen->id()));
        $definitions->defineDraft(new DefineDraft($pen, self::date(self::PUBLISHED_AT)));
    }

    #[Test]
    public function should_not_withdraw_what_was_never_published_or_before_its_latest_version(): void
    {
        $ecotone = ProductTestSupport::bootstrap();
        $pen = Definitions::pen();
        $definitions = ProductTestSupport::definitions($ecotone);
        $definitions->defineDraft(new DefineDraft($pen, self::date(self::DRAFTED_AT)));

        try {
            $definitions->withdraw(new WithdrawDefinition($pen->id(), self::date(self::VALID_FROM), self::date(self::PUBLISHED_AT)));
            self::fail('Nothing was published');
        } catch (DefinitionException $exception) {
            self::assertEquals(DefinitionException::notPublished($pen->id()), $exception);
        }
        $definitions->publishVersion(new PublishVersion($pen->id(), self::date(self::VALID_FROM), self::date(self::PUBLISHED_AT)));

        $this->expectException(DefinitionException::class);
        $definitions->withdraw(new WithdrawDefinition($pen->id(), self::date(self::VALID_FROM), self::date(self::PUBLISHED_AT)));
    }

    /**
     * @param list<object> $recorded
     *
     * @return list<object>
     */
    private static function privateEvents(array $recorded): array
    {
        return array_values(array_filter($recorded, static fn(object $event): bool => str_starts_with($event::class, 'ByDomain\ArchIM\Product\Event\\')));
    }

    /**
     * @param list<object> $recorded
     *
     * @return list<object>
     */
    private static function publicEvents(array $recorded): array
    {
        return array_values(array_filter($recorded, static fn(object $event): bool => $event instanceof \ByDomain\ArchIM\Messaging\PublicEvent));
    }

    private static function date(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date);
    }
}
