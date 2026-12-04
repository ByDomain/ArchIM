<?php

declare(strict_types=1);

namespace ArchIM\Product\Package;

use ArchIM\Product\ProductBuilder;
use ArchIM\Product\ProductDescription;
use ArchIM\Product\ProductName;
use ArchIM\Product\UuidProductIdentifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ChoicesTest extends TestCase
{
    #[Test]
    public function a_single_choice_is_exactly_one_an_optional_at_most_one_and_a_required_at_least_one(): void
    {
        $set = ProductSet::singleOf('refill', UuidProductIdentifier::random());

        self::assertSame(
            [['min' => 1, 'max' => 1], ['min' => 0, 'max' => 1], ['min' => 1, 'max' => null]],
            array_map(self::bounds(...), [SelectionRule::single($set), SelectionRule::optional($set), SelectionRule::required($set)]),
        );

        $package = new ProductBuilder(UuidProductIdentifier::random(), ProductName::of('Pen set'), ProductDescription::empty())
            ->asPackageType()
            ->withSingleChoice('pen', UuidProductIdentifier::random())
            ->withOptionalChoice('case', UuidProductIdentifier::random())
            ->withRequiredChoice('refill', UuidProductIdentifier::random())
            ->build()
        ;
        self::assertSame(
            [['min' => 1, 'max' => 1], ['min' => 0, 'max' => 1], ['min' => 1, 'max' => null]],
            array_map(self::bounds(...), $package->structure()->selectionRules()),
        );
    }

    #[Test]
    public function a_choice_counts_the_quantities_of_every_product_of_its_set(): void
    {
        $blue = UuidProductIdentifier::random();
        $black = UuidProductIdentifier::random();
        $atMostTwo = SelectionRule::isSubsetOf(ProductSet::of('refill', $blue, $black), 0, 2);

        self::assertTrue($atMostTwo->isSatisfiedBy([new SelectedProduct($blue, 1), new SelectedProduct($black, 1)]));
        self::assertFalse($atMostTwo->isSatisfiedBy([new SelectedProduct($blue, 1), new SelectedProduct($black, 2)]));
        self::assertFalse($atMostTwo->isSatisfiedBy([new SelectedProduct($blue, 3)]));
    }

    #[Test]
    public function a_selection_has_a_quantity(): void
    {
        self::assertSame(1, new SelectedProduct(UuidProductIdentifier::random(), 1)->quantity());
    }

    /** @return iterable<string, array{\Closure(ProductSet, UuidProductIdentifier): mixed, string}> */
    public static function malformed_provider(): iterable
    {
        yield 'negative minimum' => [static fn(ProductSet $set) => SelectionRule::isSubsetOf($set, -1, 1), 'Min must be >= 0'];
        yield 'maximum below the minimum' => [static fn(ProductSet $set) => SelectionRule::isSubsetOf($set, 2, 1), 'Max must be >= min'];
        yield 'no quantity selected' => [static fn(ProductSet $set, UuidProductIdentifier $id) => new SelectedProduct($id, 0), 'Quantity must be > 0'];
        yield 'set without a name' => [static fn(ProductSet $set, UuidProductIdentifier $id) => new ProductSet('', [$id]), 'ProductSet name must be defined'];
        yield 'set without products' => [static fn() => new ProductSet('refill', []), 'ProductSet must not be empty'];
        yield 'structure without sets' => [static fn(ProductSet $set) => new PackageStructure([], [SelectionRule::single($set)]), 'ProductSets must not be empty'];
        yield 'structure without rules' => [static fn(ProductSet $set) => new PackageStructure([$set], []), 'Selection rules'];
    }

    /** @param \Closure(ProductSet, UuidProductIdentifier): mixed $make */
    #[Test]
    #[DataProvider('malformed_provider')]
    public function a_malformed_choice_or_selection_is_refused(\Closure $make, string $reason): void
    {
        $id = UuidProductIdentifier::random();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($reason);

        $make(ProductSet::singleOf('refill', $id), $id);
    }

    /** @return array{min: int, max: ?int} */
    private static function bounds(SelectionRule $rule): array
    {
        $config = $rule->toConfig();

        return ['min' => $config['min'], 'max' => $config['max']];
    }
}
