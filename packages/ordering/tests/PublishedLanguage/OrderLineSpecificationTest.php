<?php

declare(strict_types=1);

namespace ArchIM\Ordering\PublishedLanguage;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class OrderLineSpecificationTest extends TestCase
{
    #[Test]
    public function excludes_any_dotted_attribute_from_features(): void
    {
        $specification = OrderLineSpecification::of(['plain' => 'kept', 'name.spaced' => 'dropped']);

        self::assertEquals(['plain' => 'kept'], $specification->features());
        self::assertEquals('dropped', $specification->get('name.spaced'));
    }

    #[Test]
    public function keeps_features_whose_value_contains_a_dot(): void
    {
        $specification = OrderLineSpecification::of(['sort' => 'auditTimeframe.startDate:asc']);

        self::assertEquals(['sort' => 'auditTimeframe.startDate:asc'], $specification->features());
    }

    #[Test]
    public function order_line_specification(): void
    {
        $specification = OrderLineSpecification::of('feature', 'value')
            ->with('component.bar', 'bar-value')
            ->with('_baz', 'baz-value')
            ->with('component.qux', 'qux-value')
            ->with('_quux', 'quux-value')
        ;

        self::assertEquals(['feature' => 'value'], $specification->features());
        self::assertEquals(['bar' => 'bar-value', 'qux' => 'qux-value'], $specification->components());
        self::assertEquals(['baz' => 'baz-value', 'quux' => 'quux-value'], $specification->preferences());
        self::assertTrue($specification->has('component.bar'));
        self::assertFalse($specification->has('bar'));
        self::assertEquals('bar-value', $specification->get('component.bar'));
        self::assertNull($specification->get('bar'));

        $emptySpecification = OrderLineSpecification::empty();
        self::assertEquals('OrderLineSpecification: []', (string) $emptySpecification);

        $specification = OrderLineSpecification::of(['foo' => 'bar']);
        self::assertEquals('OrderLineSpecification: {"foo":"bar"}', (string) $specification);
    }
}
