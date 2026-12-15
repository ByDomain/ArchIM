<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Http;

use ArchIM\DemoApp\Modules\ModuleRefused;
use ArchIM\DemoApp\Modules\ModuleUnreachable;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Twig\Environment;

/**
 * A page a module refused, or could not give, says so: what the module answered (a refusal keeps its status, `403`
 * or `404`, any other is the demo's `502`), or that the module cannot be reached (`502`, not deployed or not running).
 */
final readonly class ModuleErrorPage
{
    public function __construct(private Environment $twig) {}

    #[AsEventListener]
    public function __invoke(ExceptionEvent $event): void
    {
        $error = $event->getThrowable();
        if ($error instanceof ModuleRefused) {
            $status = \in_array($error->status, [Response::HTTP_FORBIDDEN, Response::HTTP_NOT_FOUND], true) ? $error->status : Response::HTTP_BAD_GATEWAY;
        } elseif ($error instanceof ModuleUnreachable) {
            $status = Response::HTTP_BAD_GATEWAY;
        } else {
            return;
        }
        $event->setResponse(new Response($this->twig->render('module-error.html.twig', ['error' => $error]), $status));
    }
}
