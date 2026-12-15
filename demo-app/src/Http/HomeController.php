<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Http;

use ArchIM\DemoApp\Modules\ModuleRefused;
use ArchIM\DemoApp\Modules\Modules;
use ArchIM\DemoApp\SignIn\SignedInPerson;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Twig\Environment;

/** The first page: who is signed in, and their account as Access tells it (`GET /access/v1/me`). */
final readonly class HomeController
{
    public function __construct(
        private Modules $modules,
        private Environment $twig,
    ) {}

    #[Route('/', name: 'home', methods: ['GET'])]
    public function __invoke(#[CurrentUser] SignedInPerson $person): Response
    {
        try {
            $account = $this->modules->get('access', '/access/v1/me');
            $refused = null;
        } catch (ModuleRefused $refusal) {
            $account = null;
            $refused = $refusal;
        }

        return new Response($this->twig->render('home.html.twig', ['person' => $person, 'account' => $account, 'refused' => $refused]));
    }
}
