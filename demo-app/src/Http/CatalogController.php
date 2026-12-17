<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Http;

use ArchIM\DemoApp\Catalog\EntryForm;
use ArchIM\DemoApp\Modules\ModuleRefused;
use ArchIM\DemoApp\Modules\Modules;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Uid\Uuid;
use Twig\Environment;

/**
 * Catalog's screens, on its HTTP API: what a channel offers in a locale now, the entries of a product definition, an
 * entry with its publication and its withdrawal, and drafting an entry of a product under an id the demo chooses when
 * it shows the form.
 */
final readonly class CatalogController
{
    private const string DRAFT = 'draft-catalog-entry';

    private const string CHANGE = 'change-catalog-entry';

    public function __construct(
        private Modules $modules,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private CsrfTokenManagerInterface $csrf,
        private ClockInterface $clock,
    ) {}

    /** `GET /catalog/v1/offer`: the entries offered now in the channel and the locale, `web` and `pl-PL` unless given. */
    #[Route('/catalog', name: 'offer', methods: ['GET'])]
    public function offer(Request $request): Response
    {
        $channel = trim($request->query->getString('channel')) ?: 'web';
        $locale = trim($request->query->getString('locale')) ?: 'pl-PL';
        try {
            $offer = $this->modules->get('catalog', '/catalog/v1/offer', ['channel' => $channel, 'locale' => $locale])['offer'] ?? [];
            $refused = null;
        } catch (ModuleRefused $refusal) {
            if ($refusal->status !== Response::HTTP_BAD_REQUEST) {
                throw $refusal;
            }
            [$offer, $refused] = [[], $refusal];
        }

        return new Response($this->twig->render('catalog/offer.html.twig', ['channel' => $channel, 'locale' => $locale, 'offer' => $offer, 'refused' => $refused]));
    }

    /** `GET /catalog/v1/products/{productId}/entries`: every entry of a definition, whatever its state. */
    #[Route('/catalog/products/{productId}', name: 'catalog_product', requirements: ['productId' => '.+'], methods: ['GET'])]
    public function product(string $productId): Response
    {
        $entries = $this->modules->get('catalog', '/catalog/v1/products/' . rawurlencode($productId) . '/entries')['entries'] ?? [];

        return new Response($this->twig->render('catalog/product.html.twig', ['productId' => $productId, 'entries' => $entries]));
    }

    #[Route('/catalog/entries/new', name: 'entry_new', methods: ['GET'])]
    public function new(Request $request): Response
    {
        return $this->form(EntryForm::new($request->query->getString('product')), null, Response::HTTP_OK);
    }

    /**
     * `PUT /catalog/v1/entries/{entryId}` under the id the form was shown with: sent again, it answers the entry as it
     * is. Catalog's refusal of what was asked shows in the form, under the same id.
     */
    #[Route('/catalog/entries/new', name: 'entry_draft', methods: ['POST'])]
    public function draft(Request $request): Response
    {
        $this->checkToken($request, self::DRAFT);
        $form = EntryForm::submitted($request->request);
        if (!Uuid::isValid($form->entryId)) {
            throw new BadRequestHttpException('The form names no id of the entry to draft');
        }
        try {
            $this->modules->put('catalog', '/catalog/v1/entries/' . $form->entryId, $form->entry());
        } catch (ModuleRefused $refusal) {
            if (!\in_array($refusal->status, [Response::HTTP_BAD_REQUEST, Response::HTTP_CONFLICT, Response::HTTP_UNPROCESSABLE_ENTITY], true)) {
                throw $refusal;
            }

            return $this->form($form, $refusal, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->toEntry($form->entryId);
    }

    #[Route('/catalog/entries/{entryId}', name: 'entry', requirements: ['entryId' => '[0-9a-fA-F-]{36}'], methods: ['GET'])]
    public function entry(string $entryId): Response
    {
        return new Response($this->twig->render('catalog/entry.html.twig', [
            'entry' => $this->modules->get('catalog', '/catalog/v1/entries/' . $entryId),
            'csrf' => self::CHANGE,
        ]));
    }

    /** `PUT /catalog/v1/entries/{entryId}/publication`: offered in its channels during its validity. */
    #[Route('/catalog/entries/{entryId}/publication', name: 'entry_publish', requirements: ['entryId' => '[0-9a-fA-F-]{36}'], methods: ['POST'])]
    public function publish(Request $request, string $entryId): Response
    {
        $this->checkToken($request, self::CHANGE);

        return $this->change($request, $entryId, 'publication', [], 'Catalog refused the publication: ');
    }

    /** `PUT /catalog/v1/entries/{entryId}/withdrawal`: no longer offered from now. */
    #[Route('/catalog/entries/{entryId}/withdrawal', name: 'entry_withdraw', requirements: ['entryId' => '[0-9a-fA-F-]{36}'], methods: ['POST'])]
    public function withdraw(Request $request, string $entryId): Response
    {
        $this->checkToken($request, self::CHANGE);

        return $this->change($request, $entryId, 'withdrawal', [
            'withdrawnFrom' => $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.uP'),
        ], 'Catalog refused the withdrawal: ');
    }

    /**
     * A change of an entry's state; what Catalog refuses (`409`, `422`: a definition not published, a withdrawn entry)
     * shows on the entry's page.
     *
     * @param array<string, mixed> $body
     */
    private function change(Request $request, string $entryId, string $state, array $body, string $refusedAs): RedirectResponse
    {
        try {
            $this->modules->put('catalog', '/catalog/v1/entries/' . $entryId . '/' . $state, $body);
        } catch (ModuleRefused $refusal) {
            if (!\in_array($refusal->status, [Response::HTTP_CONFLICT, Response::HTTP_UNPROCESSABLE_ENTITY], true)) {
                throw $refusal;
            }
            $session = $request->getSession();
            if ($session instanceof FlashBagAwareSessionInterface) {
                $detail = $refusal->problem['detail'] ?? $refusal->problem['title'] ?? null;
                $session->getFlashBag()->add('refused', $refusedAs . (\is_string($detail) ? $detail : $refusal->getMessage()));
            }
        }

        return $this->toEntry($entryId);
    }

    private function checkToken(Request $request, string $id): void
    {
        if (!$this->csrf->isTokenValid(new CsrfToken($id, $request->request->getString('_csrf_token')))) {
            throw new BadRequestHttpException('The form is not the demo\'s own, or has expired');
        }
    }

    private function toEntry(string $entryId): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate('entry', ['entryId' => $entryId]), Response::HTTP_SEE_OTHER);
    }

    private function form(EntryForm $form, ?ModuleRefused $refused, int $status): Response
    {
        return new Response($this->twig->render('catalog/new.html.twig', ['form' => $form, 'refused' => $refused, 'csrf' => self::DRAFT]), $status);
    }
}
