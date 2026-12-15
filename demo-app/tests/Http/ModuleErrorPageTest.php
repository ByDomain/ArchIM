<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Tests\Http;

use ArchIM\DemoApp\Http\ModuleErrorPage;
use ArchIM\DemoApp\Modules\ModuleRefused;
use ArchIM\DemoApp\Modules\ModuleUnreachable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class ModuleErrorPageTest extends TestCase
{
    /** @return iterable<string, array{\Throwable, int}> */
    public static function errors(): iterable
    {
        yield 'not allowed' => [new ModuleRefused('party', 403, ['type' => 'account-not-known']), 403];
        yield 'not found' => [new ModuleRefused('party', 404, []), 404];
        yield 'any other refusal' => [new ModuleRefused('party', 500, []), 502];
        yield 'a conflict no page handled' => [new ModuleRefused('party', 409, []), 502];
        yield 'not reachable' => [new ModuleUnreachable('party'), 502];
    }

    #[Test]
    #[DataProvider('errors')]
    public function a_page_a_module_did_not_give_says_why(\Throwable $error, int $status): void
    {
        $event = $this->event($error);

        $this->page()($event);

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame($status, $response->getStatusCode());
        self::assertSame($error->getMessage(), $response->getContent());
    }

    #[Test]
    public function any_other_error_is_left_to_the_kernel(): void
    {
        $event = $this->event(new \RuntimeException('a bug'));

        $this->page()($event);

        self::assertNull($event->getResponse());
    }

    private function page(): ModuleErrorPage
    {
        return new ModuleErrorPage(new Environment(new ArrayLoader(['module-error.html.twig' => '{{ error.message }}'])));
    }

    private function event(\Throwable $error): ExceptionEvent
    {
        return new ExceptionEvent($this->createStub(HttpKernelInterface::class), new Request(), HttpKernelInterface::MAIN_REQUEST, $error);
    }
}
