<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Http;

use ArchIM\DemoApp\Modules\ModuleRefused;
use ArchIM\DemoApp\Modules\Modules;
use ArchIM\DemoApp\Party\RegistrationForm;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Uid\Uuid;
use Twig\Environment;

/**
 * Party's screens, on its HTTP API: finding parties by name, a party with its addresses, registering a person or an
 * organization under an id the demo chooses when it shows the form.
 */
final readonly class PartiesController
{
    private const string CSRF = 'register-party';

    public function __construct(
        private Modules $modules,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private CsrfTokenManagerInterface $csrf,
    ) {}

    /** `GET /party/v1/parties?name=…`: nothing is asked of Party before a name is given. */
    #[Route('/parties', name: 'parties', methods: ['GET'])]
    public function search(Request $request): Response
    {
        $name = trim($request->query->getString('name'));
        $kind = $request->query->getString('kind');
        $parties = null;
        $refused = null;
        if ($name !== '') {
            try {
                $parties = $this->modules->get('party', '/party/v1/parties', ['name' => $name, ...\in_array($kind, ['person', 'organization'], true) ? ['kind' => $kind] : []])['parties'] ?? [];
            } catch (ModuleRefused $refusal) {
                if ($refusal->status !== Response::HTTP_BAD_REQUEST && $refusal->status !== Response::HTTP_UNPROCESSABLE_ENTITY) {
                    throw $refusal;
                }
                $refused = $refusal;
            }
        }

        return new Response($this->twig->render('parties/search.html.twig', ['name' => $name, 'kind' => $kind, 'parties' => $parties, 'refused' => $refused]));
    }

    #[Route('/parties/new', name: 'party_new', methods: ['GET'])]
    public function new(): Response
    {
        return $this->form(RegistrationForm::new(), null, Response::HTTP_OK);
    }

    /**
     * `PUT /party/v1/parties/{partyId}` under the id the form was shown with: sent again, it answers the party as it is
     * (`200`), which shows it like a new one. Party's refusal of what was asked shows in the form, under the same id.
     */
    #[Route('/parties/new', name: 'party_register', methods: ['POST'])]
    public function register(Request $request): Response
    {
        if (!$this->csrf->isTokenValid(new CsrfToken(self::CSRF, $request->request->getString('_csrf_token')))) {
            throw new BadRequestHttpException('The form is not the demo\'s own, or has expired');
        }
        $form = RegistrationForm::submitted($request->request);
        if (!Uuid::isValid($form->partyId)) {
            throw new BadRequestHttpException('The form names no id of the party to register');
        }
        try {
            $this->modules->put('party', '/party/v1/parties/' . $form->partyId, $form->registration());
        } catch (ModuleRefused $refusal) {
            if (!\in_array($refusal->status, [Response::HTTP_BAD_REQUEST, Response::HTTP_CONFLICT, Response::HTTP_UNPROCESSABLE_ENTITY], true)) {
                throw $refusal;
            }

            return $this->form($form, $refusal, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new RedirectResponse($this->urls->generate('party', ['partyId' => $form->partyId]), Response::HTTP_SEE_OTHER);
    }

    /** `GET /party/v1/parties/{partyId}` and its addresses. */
    #[Route('/parties/{partyId}', name: 'party', requirements: ['partyId' => '[0-9a-fA-F-]{36}'], methods: ['GET'])]
    public function party(string $partyId): Response
    {
        $party = $this->modules->get('party', '/party/v1/parties/' . $partyId);
        $addresses = $this->modules->get('party', '/party/v1/parties/' . $partyId . '/addresses')['addresses'] ?? [];

        return new Response($this->twig->render('parties/party.html.twig', ['party' => $party, 'addresses' => $addresses]));
    }

    private function form(RegistrationForm $form, ?ModuleRefused $refused, int $status): Response
    {
        return new Response($this->twig->render('parties/new.html.twig', [
            'form' => $form,
            'refused' => $refused,
            'roles' => RegistrationForm::ROLES,
            'identifierTypes' => RegistrationForm::IDENTIFIER_TYPES,
            'csrf' => self::CSRF,
        ]), $status);
    }
}
