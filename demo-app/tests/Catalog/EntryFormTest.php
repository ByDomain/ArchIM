<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Catalog;

use ArchIM\DemoApp\Catalog\EntryForm;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;

final class EntryFormTest extends TestCase
{
    #[Test]
    public function an_entry_offers_its_product_under_a_name_in_a_locale_in_its_channels(): void
    {
        $form = EntryForm::submitted(new InputBag([
            'entryId' => 'e1',
            'product' => 'pen-p100',
            'locale' => ' pl-PL ',
            'name' => ' Długopis P-100 ',
            'description' => ' Kulkowy ',
            'channels' => ' web, ,shop ',
        ]));

        self::assertSame([
            'product' => 'pen-p100',
            'texts' => [['locale' => 'pl-PL', 'name' => 'Długopis P-100', 'description' => 'Kulkowy']],
            'channels' => ['web', 'shop'],
            'metadata' => [],
        ], $form->entry());
    }

    /** A draft may have no text and no channel; Catalog asks for them at publication. */
    #[Test]
    public function a_draft_without_a_name_or_a_description_has_no_text(): void
    {
        self::assertSame(
            ['product' => 'pen-p100', 'texts' => [], 'channels' => [], 'metadata' => []],
            EntryForm::submitted(new InputBag(['product' => 'pen-p100', 'locale' => 'pl-PL', 'name' => ' ', 'channels' => '']))->entry(),
        );
        self::assertSame(
            [['locale' => 'pl-PL', 'name' => '', 'description' => 'Kulkowy']],
            EntryForm::submitted(new InputBag(['product' => 'pen-p100', 'locale' => 'pl-PL', 'description' => 'Kulkowy']))->entry()['texts'],
            'a description without a name is sent, for Catalog to refuse',
        );
    }

    #[Test]
    public function a_new_form_has_a_new_id_for_its_product_which_the_form_sent_keeps(): void
    {
        $form = EntryForm::new('pen-p100');

        self::assertMatchesRegularExpression('#^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$#', $form->entryId);
        self::assertSame(['pen-p100', 'pl-PL', 'web'], [$form->product, $form->locale, $form->channels]);
        self::assertNotSame($form->entryId, EntryForm::new('pen-p100')->entryId);
        self::assertSame($form->entryId, EntryForm::submitted(new InputBag(['entryId' => $form->entryId]))->entryId);
    }
}
