<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Product\Package;

use ByDomain\ArchIM\Product\TextualProductIdentifier;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PackageStructureTest extends TestCase
{
    #[Test]
    public function should_key_product_sets_by_name_whatever_keys_they_are_given_with(): void
    {
        $bags = ProductSet::of('bags', TextualProductIdentifier::of('bag'));

        self::assertEquals(new PackageStructure(['bags' => $bags], [SelectionRule::single($bags)]), new PackageStructure([$bags], [SelectionRule::single($bags)]));
        self::assertSame(['bags'], array_keys(new PackageStructure([$bags], [SelectionRule::single($bags)])->productSets()));
    }

    #[Test]
    public function should_reject_two_product_sets_of_the_same_name(): void
    {
        $bags = ProductSet::of('bags', TextualProductIdentifier::of('bag'));

        $this->expectExceptionMessage('Product set names must be unique');
        new PackageStructure([$bags, ProductSet::of('bags', TextualProductIdentifier::of('other'))], [SelectionRule::single($bags)]);
    }
}
