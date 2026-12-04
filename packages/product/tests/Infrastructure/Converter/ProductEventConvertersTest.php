<?php

declare(strict_types=1);

namespace ArchIM\Product\Infrastructure\Converter;

use ArchIM\Product\Event;
use ArchIM\Product\Fixtures\Definitions;
use ArchIM\Product\Package\PackageStructure;
use ArchIM\Product\Package\ProductSet;
use ArchIM\Product\Package\SelectionRule;
use ArchIM\Product\PackageType;
use ArchIM\Product\ProductDescription;
use ArchIM\Product\ProductKind;
use ArchIM\Product\ProductMetadata;
use ArchIM\Product\ProductName;
use ArchIM\Product\ProductTrackingStrategy;
use ArchIM\Product\PublishedLanguage\ProductRelationshipId;
use ArchIM\Product\Relationship\ProductRelationshipType;
use ArchIM\Product\TextualProductIdentifier;
use ArchIM\Product\UuidProductIdentifier;
use ArchIM\Quantity\Quantity;
use ArchIM\Quantity\Unit;
use ArchIM\Validity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProductEventConvertersTest extends TestCase
{
    private const string AT = '2026-11-26T09:00:00.123456+00:00';

    #[Test]
    #[DataProvider('event_provider')]
    public function a_private_event_survives_the_event_store_shape(object $event): void
    {
        self::assertEquals($event, $this->converter('to', $event::class)($this->stored($event)));
    }

    #[Test]
    public function every_private_event_has_converters_and_a_case_here(): void
    {
        $covered = array_map(static fn(array $case): string => $case[0]::class, iterator_to_array(self::event_provider()));

        foreach (glob(__DIR__ . '/../../../src/Event/*.php') ?: [] as $file) {
            $class = 'ArchIM\Product\Event\\' . basename($file, '.php');
            self::assertContains($class, $covered);
        }
    }

    #[Test]
    public function an_empty_metadata_and_an_unbounded_choice_survive_as_json(): void
    {
        $id = TextualProductIdentifier::of('bundle-minimal');
        $set = ProductSet::of('any', TextualProductIdentifier::of('a'));
        $bundle = new PackageType($id, ProductName::of('Minimal'), ProductDescription::empty(), ProductTrackingStrategy::IDENTICAL, ProductMetadata::empty(), \ArchIM\Product\Applicability\ApplicabilityConstraint::alwaysTrue(), new PackageStructure([$set], [SelectionRule::required($set)]));

        $stored = $this->stored(new Event\DraftDefined($id, $bundle, new \DateTimeImmutable(self::AT)));

        self::assertSame([], $stored['definition']['metadata']);
        self::assertNull($stored['definition']['selectionRules'][0]['max']);
        self::assertEquals($bundle, $this->converter('to', Event\DraftDefined::class)($stored)->definition);
    }

    #[Test]
    public function every_metadata_entry_survives_as_json(): void
    {
        $id = TextualProductIdentifier::of('bundle-tagged');
        $set = ProductSet::of('any', TextualProductIdentifier::of('a'));
        $bundle = new PackageType($id, ProductName::of('Tagged'), ProductDescription::empty(), ProductTrackingStrategy::IDENTICAL, ProductMetadata::of(['category' => 'pens', 'season' => 'winter']), \ArchIM\Product\Applicability\ApplicabilityConstraint::alwaysTrue(), new PackageStructure([$set], [SelectionRule::single($set)]));

        $stored = $this->stored(new Event\DraftDefined($id, $bundle, new \DateTimeImmutable(self::AT)));

        self::assertSame([['key' => 'category', 'value' => 'pens'], ['key' => 'season', 'value' => 'winter']], $stored['definition']['metadata']);
        self::assertEquals($bundle, $this->converter('to', Event\DraftDefined::class)($stored)->definition);
    }

    /** @return iterable<string, array{\Closure(): mixed, string}> */
    public static function unknown_shape_provider(): iterable
    {
        yield 'identifier of an unknown type in a definition' => [static fn() => DefinitionShape::toIdentifier(['type' => 'ean', 'value' => '5901234123457']), 'Unknown product identifier type: ean'];
        yield 'identifier of an unknown type in a column' => [static fn() => new ProductIdentifierConverter()->convertTo(['type' => 'ean', 'value' => '5901234123457']), 'Unable to convert product identifier type: ean'];
        yield 'date without a time' => [static fn() => StoredValues::toDate('2026-11-26'), 'Not a stored date: 2026-11-26'];
    }

    /** @param \Closure(): mixed $read */
    #[Test]
    #[DataProvider('unknown_shape_provider')]
    public function a_stored_value_of_an_unknown_shape_is_refused(\Closure $read, string $reason): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        $read();
    }

    /** @return iterable<string, array{\ArchIM\Product\ProductIdentifier}> */
    public static function identifier_provider(): iterable
    {
        yield 'uuid' => [UuidProductIdentifier::random()];
        yield 'textual' => [TextualProductIdentifier::of('pen-p100')];
    }

    #[Test]
    #[DataProvider('identifier_provider')]
    public function a_product_identifier_survives_its_converter(\ArchIM\Product\ProductIdentifier $identifier): void
    {
        $converter = new ProductIdentifierConverter();

        self::assertEquals($identifier, $converter->convertTo($converter->convertFrom($identifier)));
    }

    #[Test]
    public function the_command_ending_a_relationship_survives_the_housekeeping_channel(): void
    {
        $command = new \ArchIM\Product\PublishedLanguage\Command\InvalidateProductRelationship(ProductRelationshipId::random(), new \DateTimeImmutable('2027-02-28T23:59:59.999999+00:00'), new \DateTimeImmutable(self::AT));
        $converters = new ProductRelationshipEventConverters();

        self::assertEquals($command, $converters->toInvalidateProductRelationship(json_decode(json_encode($converters->fromInvalidateProductRelationship($command), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR)));
    }

    /** @return iterable<string, array{object}> */
    public static function event_provider(): iterable
    {
        $at = new \DateTimeImmutable(self::AT);
        $pen = Definitions::pen();
        $bundle = Definitions::laptopBundle();

        yield 'draft of a product type' => [new Event\DraftDefined($pen->id(), $pen, $at)];
        yield 'draft of a package type' => [new Event\DraftDefined($bundle->id(), $bundle, $at)];
        yield 'draft discarded' => [new Event\DraftDiscarded($pen->id(), $at)];
        yield 'version published' => [new Event\VersionPublished($pen->id(), 3, $pen, $at->modify('+1 month'), $at)];
        yield 'definition withdrawn' => [new Event\DefinitionWithdrawn($bundle->id(), ProductKind::PACKAGE_TYPE, $at->modify('+1 year'), $at)];
        yield 'composition with a bounded validity' => [new Event\ProductRelationshipAdded(ProductRelationshipId::random(), $pen->id(), $bundle->id(), ProductRelationshipType::CONSISTS_OF, Quantity::of('2.5', Unit::meters()), Validity::between($at, $at->modify('+1 year')), $at)];
        yield 'compatibility always valid' => [new Event\ProductRelationshipAdded(ProductRelationshipId::random(), $pen->id(), $bundle->id(), ProductRelationshipType::COMPATIBLE_WITH, null, Validity::always(), $at)];
        yield 'relationship invalidated' => [new Event\ProductRelationshipInvalidated(ProductRelationshipId::random(), $pen->id(), $bundle->id(), ProductRelationshipType::REPLACED_BY, $at->modify('+1 month'), $at)];
    }

    /** @return array<string, mixed> as stored: through JSON */
    private function stored(object $event): array
    {
        return json_decode(json_encode($this->converter('from', $event::class)($event), \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function converter(string $direction, string $eventClass): \Closure
    {
        foreach ([new DefinitionEventConverters(), new ProductRelationshipEventConverters()] as $converters) {
            foreach (new \ReflectionObject($converters)->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                $type = $direction === 'from' ? $method->getParameters()[0]->getType() : $method->getReturnType();
                if ($type instanceof \ReflectionNamedType && $type->getName() === $eventClass) {
                    return $method->getClosure($converters);
                }
            }
        }

        self::fail(\sprintf('No converter %s %s', $direction, $eventClass));
    }
}
