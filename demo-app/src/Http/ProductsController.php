<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Http;

use ArchIM\DemoApp\Modules\ModuleRefused;
use ArchIM\DemoApp\Modules\Modules;
use ArchIM\DemoApp\Product\ProductTypeForm;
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
 * Product's screens, on its HTTP API: finding definitions valid now, a definition with its versions and its draft,
 * defining the draft of a new product type under an id the demo chooses when it shows the form, and publishing a
 * draft as the next version, valid from now.
 */
final readonly class ProductsController
{
    private const string DEFINE = 'define-product-type';

    private const string PUBLISH = 'publish-product';

    public function __construct(
        private Modules $modules,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private CsrfTokenManagerInterface $csrf,
        private ClockInterface $clock,
    ) {}

    /** `GET /product/v1/definitions`: the definitions with a version valid now, of the name and kind given. */
    #[Route('/products', name: 'products', methods: ['GET'])]
    public function search(Request $request): Response
    {
        $name = trim($request->query->getString('name'));
        $kind = $request->query->getString('kind');
        $query = [
            ...$name !== '' ? ['name' => $name] : [],
            ...\in_array($kind, ['PRODUCT_TYPE', 'PACKAGE_TYPE'], true) ? ['kind' => $kind] : [],
        ];
        try {
            $definitions = $this->modules->get('product', '/product/v1/definitions', $query)['definitions'] ?? [];
            $refused = null;
        } catch (ModuleRefused $refusal) {
            if ($refusal->status !== Response::HTTP_BAD_REQUEST) {
                throw $refusal;
            }
            [$definitions, $refused] = [[], $refusal];
        }

        return new Response($this->twig->render('products/search.html.twig', ['name' => $name, 'kind' => $kind, 'definitions' => $definitions, 'refused' => $refused]));
    }

    #[Route('/products/new', name: 'product_new', methods: ['GET'])]
    public function new(): Response
    {
        return $this->form(ProductTypeForm::new(), null, Response::HTTP_OK);
    }

    /**
     * `PUT /product/v1/definitions/{productId}/draft` under the id the form was shown with: sent again, it answers the
     * draft as it is. Product's refusal of what was asked shows in the form, under the same id.
     */
    #[Route('/products/new', name: 'product_define', methods: ['POST'])]
    public function define(Request $request): Response
    {
        $this->checkToken($request, self::DEFINE);
        $form = ProductTypeForm::submitted($request->request);
        if (!Uuid::isValid($form->productId)) {
            throw new BadRequestHttpException('The form names no id of the product to define');
        }
        try {
            $this->modules->put('product', '/product/v1/definitions/' . $form->productId . '/draft', $form->draft());
        } catch (ModuleRefused $refusal) {
            if (!\in_array($refusal->status, [Response::HTTP_BAD_REQUEST, Response::HTTP_CONFLICT, Response::HTTP_UNPROCESSABLE_ENTITY], true)) {
                throw $refusal;
            }

            return $this->form($form, $refusal, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->toProduct($form->productId);
    }

    /**
     * `POST /product/v1/definitions/{productId}/versions`: the draft becomes the next version, valid from now. What
     * Product refuses (no draft any more, a moment not after the latest version's) shows on the definition's page.
     */
    #[Route('/products/{productId}/publication', name: 'product_publish', requirements: ['productId' => '.+'], methods: ['POST'])]
    public function publish(Request $request, string $productId): Response
    {
        $this->checkToken($request, self::PUBLISH);
        try {
            $this->modules->post('product', '/product/v1/definitions/' . rawurlencode($productId) . '/versions', [
                'validFrom' => $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.uP'),
            ]);
        } catch (ModuleRefused $refusal) {
            if (!\in_array($refusal->status, [Response::HTTP_CONFLICT, Response::HTTP_UNPROCESSABLE_ENTITY], true)) {
                throw $refusal;
            }
            $session = $request->getSession();
            if ($session instanceof FlashBagAwareSessionInterface) {
                $session->getFlashBag()->add('refused', 'Product refused the publication: ' . self::problem($refusal));
            }
        }

        return $this->toProduct($productId);
    }

    /**
     * The version valid now (none when every version ended or none is published yet), every version, the draft. An id
     * is the client's text, slashes too: it is the rest of the path (a definition whose id is `new` is the form's).
     */
    #[Route('/products/{productId}', name: 'product', requirements: ['productId' => '.+'], methods: ['GET'])]
    public function product(string $productId): Response
    {
        $path = '/product/v1/definitions/' . rawurlencode($productId);
        $versions = $this->modules->get('product', $path . '/versions')['versions'] ?? [];

        return new Response($this->twig->render('products/product.html.twig', [
            'productId' => $productId,
            'versions' => $versions,
            'current' => $this->unlessMissing(fn(): array => $this->modules->get('product', $path)),
            'draft' => $this->unlessMissing(fn(): array => $this->modules->get('product', $path . '/draft')),
            'publish' => self::PUBLISH,
        ]));
    }

    /**
     * @param callable(): array<string, mixed> $read
     *
     * @return array<string, mixed>|null
     */
    private function unlessMissing(callable $read): ?array
    {
        try {
            return $read();
        } catch (ModuleRefused $refusal) {
            if ($refusal->status !== Response::HTTP_NOT_FOUND) {
                throw $refusal;
            }

            return null;
        }
    }

    private function checkToken(Request $request, string $id): void
    {
        if (!$this->csrf->isTokenValid(new CsrfToken($id, $request->request->getString('_csrf_token')))) {
            throw new BadRequestHttpException('The form is not the demo\'s own, or has expired');
        }
    }

    private function toProduct(string $productId): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate('product', ['productId' => $productId]), Response::HTTP_SEE_OTHER);
    }

    private static function problem(ModuleRefused $refusal): string
    {
        $detail = $refusal->problem['detail'] ?? $refusal->problem['title'] ?? null;

        return \is_string($detail) ? $detail : $refusal->getMessage();
    }

    private function form(ProductTypeForm $form, ?ModuleRefused $refused, int $status): Response
    {
        return new Response($this->twig->render('products/new.html.twig', [
            'form' => $form,
            'refused' => $refused,
            'trackingStrategies' => ProductTypeForm::TRACKING_STRATEGIES,
            'csrf' => self::DEFINE,
        ]), $status);
    }
}
