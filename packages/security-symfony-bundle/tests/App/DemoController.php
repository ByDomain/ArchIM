<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\App;

use ArchIM\SecuritySymfonyBundle\User\Caller;
use ArchIM\SecuritySymfonyBundle\User\SecuredResource;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** A module's API, as its bundle guards it: every item with a permission held everywhere, one item also on it. */
final readonly class DemoController
{
    public const string PREFIX = '/demo/v1';

    public function __construct(private AuthorizationCheckerInterface $authorization) {}

    #[IsGranted('demo.view')]
    public function items(#[CurrentUser] Caller $caller): JsonResponse
    {
        return new JsonResponse(['items' => [], 'account' => $caller->accountId, 'party' => $caller->party]);
    }

    public function item(string $id): JsonResponse
    {
        if (!$this->authorization->isGranted('demo.view', new SecuredResource('item', $id))) {
            throw new AccessDeniedException();
        }

        return new JsonResponse(['id' => $id]);
    }
}
