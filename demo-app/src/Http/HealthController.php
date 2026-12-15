<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Http;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** The demo serves requests: the check of its container and of a load balancer, open to anyone. */
final readonly class HealthController
{
    #[Route('/health', name: 'health', methods: ['GET'])]
    public function __invoke(): Response
    {
        return new Response('ok', Response::HTTP_OK, ['Content-Type' => 'text/plain']);
    }
}
