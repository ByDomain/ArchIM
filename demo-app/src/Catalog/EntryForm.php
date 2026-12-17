<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Catalog;

use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Uid\Uuid;

/**
 * What the form of a catalog entry asks, as Catalog's entry takes it (`PUT /catalog/v1/entries/{entryId}`): the product
 * definition it offers, a name and a description in one locale and the channels it is offered in (comma-separated). It
 * is valid always and has no metadata nor categories. The demo checks nothing Catalog checks: Catalog answers what is
 * wrong, and the form shows it.
 *
 * The entry's id, a UUID, is chosen when the form is shown and goes with it, so a form sent twice drafts one entry:
 * Catalog answers the same content again as it is.
 */
final readonly class EntryForm
{
    public function __construct(
        public string $entryId,
        public string $product,
        public string $locale = 'pl-PL',
        public string $name = '',
        public string $description = '',
        public string $channels = 'web',
    ) {}

    /** A form for a new entry of a product, under a new id. */
    public static function new(string $product): self
    {
        return new self(Uuid::v4()->toRfc4122(), $product);
    }

    /** @param InputBag<bool|float|int|string|null> $form */
    public static function submitted(InputBag $form): self
    {
        return new self(
            entryId: $form->getString('entryId'),
            product: $form->getString('product'),
            locale: trim($form->getString('locale')),
            name: trim($form->getString('name')),
            description: trim($form->getString('description')),
            channels: trim($form->getString('channels')),
        );
    }

    /** @return array<string, mixed> the body of the entry; a draft may have no text and no channel */
    public function entry(): array
    {
        return [
            'product' => $this->product,
            'texts' => $this->name === '' && $this->description === '' ? [] : [['locale' => $this->locale, 'name' => $this->name, 'description' => $this->description]],
            'channels' => array_values(array_filter(array_map('trim', explode(',', $this->channels)), static fn(string $channel): bool => $channel !== '')),
            'metadata' => [],
        ];
    }
}
