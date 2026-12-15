<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\SignIn;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** A page that needs the person's tokens, once they are gone, sends the browser to sign in again. */
#[AsEventListener]
final readonly class SignInAgain
{
    public function __construct(private UrlGeneratorInterface $urls) {}

    public function __invoke(ExceptionEvent $event): void
    {
        if ($event->getThrowable() instanceof SignInRequired) {
            $event->setResponse(new RedirectResponse($this->urls->generate('sign_in')));
        }
    }
}
