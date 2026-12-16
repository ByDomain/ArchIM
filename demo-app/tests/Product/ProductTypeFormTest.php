<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Product;

use ArchIM\DemoApp\Product\ProductTypeForm;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;

final class ProductTypeFormTest extends TestCase
{
    private const string PRODUCT = '0d6f1c2a-7b3e-4f5a-8c9d-1e2f3a4b5c6d';

    #[Test]
    public function a_product_type_is_drafted_with_its_features(): void
    {
        $form = ProductTypeForm::submitted(new InputBag([
            'productId' => self::PRODUCT,
            'name' => ' Pen P-100 ',
            'description' => 'A ballpoint pen',
            'trackingStrategy' => 'BATCH_TRACKED',
            'unitSymbol' => 'pcs',
            'unitName' => 'pieces',
            'features' => [
                ['name' => 'colour', 'values' => ' blue, ,black ', 'mandatory' => '1'],
                ['name' => 'engraving', 'values' => ''],
                ['name' => '', 'values' => 'ignored'],
            ],
        ]));

        self::assertSame([
            'kind' => 'PRODUCT_TYPE',
            'id' => ['type' => 'UUID', 'value' => self::PRODUCT],
            'name' => 'Pen P-100',
            'description' => 'A ballpoint pen',
            'metadata' => [],
            'applicability' => ['type' => 'alwaysTrue'],
            'trackingStrategy' => 'BATCH_TRACKED',
            'preferredUnit' => ['symbol' => 'pcs', 'name' => 'pieces'],
            'features' => [
                ['name' => 'colour', 'mandatory' => true, 'constraint' => ['type' => 'ALLOWED_VALUES', 'allowedValues' => ['blue', 'black']]],
                ['name' => 'engraving', 'mandatory' => false, 'constraint' => ['type' => 'UNCONSTRAINED', 'valueType' => 'TEXT']],
            ],
        ], $form->draft());
    }

    #[Test]
    public function a_form_takes_no_more_features_than_it_shows_and_shows_the_rows_left_empty(): void
    {
        $rows = array_fill(0, 5, ['name' => 'f', 'values' => '']);

        self::assertCount(ProductTypeForm::FEATURES, ProductTypeForm::submitted(new InputBag(['features' => $rows]))->features);
        self::assertSame(
            [['name' => 'colour', 'mandatory' => false, 'values' => 'blue'], ['name' => '', 'mandatory' => false, 'values' => ''], ['name' => '', 'mandatory' => false, 'values' => '']],
            ProductTypeForm::submitted(new InputBag(['features' => [['name' => 'colour', 'values' => 'blue', 'mandatory' => 'yes']]]))->rows(),
        );
    }

    #[Test]
    public function a_new_form_has_a_new_id_which_the_form_sent_keeps(): void
    {
        $form = ProductTypeForm::new();

        self::assertMatchesRegularExpression('#^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$#', $form->productId);
        self::assertNotSame($form->productId, ProductTypeForm::new()->productId);
        self::assertSame($form->productId, ProductTypeForm::submitted(new InputBag(['productId' => $form->productId]))->productId);
        self::assertCount(ProductTypeForm::FEATURES, $form->rows());
    }
}
