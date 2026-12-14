<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Http;

use ArchIM\Catalog\Entry\WithdrawalReason;
use ArchIM\Catalog\PublishedLanguage\CatalogEntryGateway;
use ArchIM\Catalog\PublishedLanguage\Command\PublishCatalogEntry;
use ArchIM\Catalog\PublishedLanguage\Command\WithdrawCatalogEntry;
use ArchIM\CatalogSymfonyBundle\Security\CatalogPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** An entry offered from its publication on, and no more from its withdrawal on. Both are made once: repeated, they change nothing. */
final readonly class PublicationController
{
    public function __construct(
        private CatalogEntryGateway $gateway,
        private Entries $entries,
    ) {}

    /**
     * `PUT /catalog/v1/entries/{entryId}/publication`: the draft is published, offered in its channels during its
     * validity. It needs a channel and a text, and a product Catalog knows as published during its validity.
     */
    #[IsGranted(CatalogPermissions::PUBLISH)]
    public function publish(string $entryId): Response
    {
        $id = $this->entries->existing($entryId)->entryId;
        // decided anew at every attempt: a publication another request made meanwhile makes this one a repetition
        ConcurrentChange::retried(function () use ($entryId, $id): void {
            if ($this->entries->existing($entryId)->status !== 'published') {
                $this->gateway->publish(new PublishCatalogEntry($id, $this->entries->now()));
            }
        });

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * `PUT /catalog/v1/entries/{entryId}/withdrawal`: the entry is no longer offered from `withdrawnFrom` (possibly
     * ahead) on. A withdrawn entry stays withdrawn: a later withdrawal changes nothing.
     */
    #[IsGranted(CatalogPermissions::PUBLISH)]
    public function withdraw(string $entryId, Request $request): Response
    {
        $id = $this->entries->existing($entryId)->entryId;
        $withdrawnFrom = JsonBody::of($request)->moment('withdrawnFrom');
        ConcurrentChange::retried(fn() => $this->gateway->withdraw(new WithdrawCatalogEntry($id, $withdrawnFrom, WithdrawalReason::MANUAL, $this->entries->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
