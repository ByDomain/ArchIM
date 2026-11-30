<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Catalog\Infrastructure\Converter;

use ByDomain\ArchIM\Catalog\Entry\WithdrawalReason;
use ByDomain\ArchIM\Catalog\Event;
use ByDomain\ArchIM\Catalog\Fixtures\Entries;
use ByDomain\ArchIM\Catalog\PublishedLanguage\CatalogEntryId;
use ByDomain\ArchIM\Catalog\PublishedLanguage\ProductId;
use ByDomain\ArchIM\Validity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CatalogEntryEventConvertersTest extends TestCase
{
    /** @return iterable<string, array{object, string, string}> */
    public static function event_provider(): iterable
    {
        $entry = CatalogEntryId::random();
        $product = ProductId::of('0b9e6a52-3c1d-4e8f-a7b6-5d4c3b2a1f0e');
        $at = new \DateTimeImmutable('2026-11-20T09:00:00.123456+00:00');
        $bounded = Entries::pen(Validity::between(new \DateTimeImmutable('2026-12-01T00:00:00+00:00'), new \DateTimeImmutable('2027-12-31T23:59:59.999999+00:00')));

        yield 'created' => [new Event\CatalogEntryCreated($entry, $product, Entries::pen(), $at), 'fromCreated', 'toCreated'];
        yield 'created, empty and open' => [new Event\CatalogEntryCreated($entry, $product, Entries::empty(Validity::always()), $at), 'fromCreated', 'toCreated'];
        yield 'revised' => [new Event\CatalogEntryRevised($entry, $product, $bounded, true, $at), 'fromRevised', 'toRevised'];
        yield 'published' => [new Event\CatalogEntryPublished($entry, $product, $bounded, $at), 'fromPublished', 'toPublished'];
        yield 'withdrawn' => [new Event\CatalogEntryWithdrawn($entry, $product, new \DateTimeImmutable('2027-03-01T00:00:00+00:00'), WithdrawalReason::PRODUCT_WITHDRAWN, false, $at), 'fromWithdrawn', 'toWithdrawn'];
    }

    #[Test]
    #[DataProvider('event_provider')]
    public function a_stored_event_reads_back_whole(object $event, string $from, string $to): void
    {
        $converters = new CatalogEntryEventConverters();
        $stored = json_decode(json_encode($converters->{$from}($event), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);

        self::assertEquals($event, $converters->{$to}($stored));
    }

    #[Test]
    public function an_empty_list_of_texts_and_metadata_is_stored_as_a_list(): void
    {
        $stored = json_encode(ContentShape::of(Entries::empty()), \JSON_THROW_ON_ERROR);

        self::assertStringContainsString('"texts":[]', $stored);
        self::assertStringContainsString('"metadata":[]', $stored);
    }
}
