<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Http;

use ArchIM\DemoApp\Modules\ModuleRefused;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

/**
 * Where a module's refusal shows: what it refuses in a form (`400`, `409`, `422`) in the form, what it refuses in a
 * change asked from a page (`409`, `422`, and `400` of what was filled in on it) on that page; any other refusal is the page's own (ModuleErrorPage).
 */
final class Refusals
{
    /** @throws ModuleRefused when the refusal is not of what the form asked */
    public static function inForm(ModuleRefused $refusal, string $refusedAs): string
    {
        if (!\in_array($refusal->status, [Response::HTTP_BAD_REQUEST, Response::HTTP_CONFLICT, Response::HTTP_UNPROCESSABLE_ENTITY], true)) {
            throw $refusal;
        }

        return $refusedAs . self::detail($refusal);
    }

    /**
     * A change asked with what was filled in on the page (a value, a reason) may be malformed too (`400`).
     *
     * @throws ModuleRefused when the refusal is not of the change asked
     */
    public static function onThePage(Request $request, ModuleRefused $refusal, string $refusedAs, bool $withWhatWasFilledIn = false): void
    {
        $statuses = [Response::HTTP_CONFLICT, Response::HTTP_UNPROCESSABLE_ENTITY, ...($withWhatWasFilledIn ? [Response::HTTP_BAD_REQUEST] : [])];
        if (!\in_array($refusal->status, $statuses, true)) {
            throw $refusal;
        }
        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('refused', $refusedAs . self::detail($refusal));
        }
    }

    private static function detail(ModuleRefused $refusal): string
    {
        $detail = $refusal->problem['detail'] ?? $refusal->problem['title'] ?? null;

        return \is_string($detail) ? $detail : $refusal->getMessage();
    }
}
