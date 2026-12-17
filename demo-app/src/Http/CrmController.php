<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Http;

use ArchIM\DemoApp\Crm\ConsentForm;
use ArchIM\DemoApp\Crm\InteractionForm;
use ArchIM\DemoApp\Crm\NotAMoment;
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
 * CRM's screens of a party, on its HTTP API: its timeline, recording an interaction about it under an id the demo
 * chooses when it shows the form, an interaction with its retraction, and the consents of a person with giving and
 * withdrawing one. Moments are taken in the demo's time zone and sent in UTC; one that is no moment there is refused by
 * the demo, which cannot send it in UTC.
 */
final readonly class CrmController
{
    private const string UUID = '[0-9a-fA-F-]{36}';

    private const string WORD = '[^/]+';

    private const int TIMELINE = 20;

    private const string RECORD = 'record-interaction';

    private const string RETRACT = 'retract-interaction';

    private const string CONSENT = 'change-consent';

    public function __construct(
        private Modules $modules,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private CsrfTokenManagerInterface $csrf,
        private ClockInterface $clock,
        private string $timeZone,
    ) {}

    /** `GET /crm/v1/parties/{partyId}/timeline`: the latest interactions, those before `before` to read further back. */
    #[Route('/crm/parties/{partyId}/timeline', name: 'crm_timeline', requirements: ['partyId' => self::UUID], methods: ['GET'])]
    public function timeline(Request $request, string $partyId): Response
    {
        $before = $request->query->getString('before');
        $timeline = $this->modules->get('crm', '/crm/v1/parties/' . $partyId . '/timeline', ['limit' => self::TIMELINE, ...($before === '' ? [] : ['before' => $before])]);
        $interactions = \is_array($timeline['interactions'] ?? null) ? $timeline['interactions'] : [];

        return new Response($this->twig->render('crm/timeline.html.twig', [
            'partyId' => $partyId,
            'interactions' => $interactions,
            'earlier' => \count($interactions) === self::TIMELINE ? (end($interactions)['occurredAt'] ?? null) : null,
        ]));
    }

    #[Route('/crm/interactions/new', name: 'crm_interaction_new', methods: ['GET'])]
    public function newInteraction(Request $request): Response
    {
        return $this->interactionForm(InteractionForm::new($request->query->getString('about'), $this->clock->now(), $this->timeZone), null, Response::HTTP_OK);
    }

    /**
     * `PUT /crm/v1/interactions/{interactionId}` under the id the form was shown with: sent again, it answers the
     * interaction as it is. CRM's refusal of what was asked shows in the form, under the same id.
     */
    #[Route('/crm/interactions/new', name: 'crm_interaction_record', methods: ['POST'])]
    public function recordInteraction(Request $request): Response
    {
        $this->checkToken($request, self::RECORD);
        $form = InteractionForm::submitted($request->request);
        if (!Uuid::isValid($form->interactionId)) {
            throw new BadRequestHttpException('The form names no id of the interaction to record');
        }
        try {
            $interaction = $form->interaction($this->timeZone);
        } catch (NotAMoment $notAMoment) {
            return $this->interactionForm($form, $notAMoment->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        try {
            $this->modules->put('crm', '/crm/v1/interactions/' . $form->interactionId, $interaction);
        } catch (ModuleRefused $refusal) {
            return $this->interactionForm($form, self::refusedInForm($refusal, 'CRM refused the interaction: '), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->redirect('crm_interaction', ['interactionId' => $form->interactionId]);
    }

    #[Route('/crm/interactions/{interactionId}', name: 'crm_interaction', requirements: ['interactionId' => self::UUID], methods: ['GET'])]
    public function interaction(string $interactionId): Response
    {
        return new Response($this->twig->render('crm/interaction.html.twig', [
            'interaction' => $this->modules->get('crm', '/crm/v1/interactions/' . $interactionId),
            'csrf' => self::RETRACT,
        ]));
    }

    /** `DELETE /crm/v1/interactions/{interactionId}`: recorded by mistake, it leaves the timelines. */
    #[Route('/crm/interactions/{interactionId}/retraction', name: 'crm_interaction_retract', requirements: ['interactionId' => self::UUID], methods: ['POST'])]
    public function retractInteraction(Request $request, string $interactionId): Response
    {
        $this->checkToken($request, self::RETRACT);
        try {
            $this->modules->delete('crm', '/crm/v1/interactions/' . $interactionId);
        } catch (ModuleRefused $refusal) {
            $this->refusedOnThePage($request, $refusal, 'CRM refused the retraction: ');
        }

        return $this->redirect('crm_interaction', ['interactionId' => $interactionId]);
    }

    /** `GET /crm/v1/consents/{personId}`: every consent of a person as given, and the form giving one. */
    #[Route('/crm/persons/{personId}/consents', name: 'crm_consents', requirements: ['personId' => self::UUID], methods: ['GET'])]
    public function consents(string $personId): Response
    {
        return $this->consentsPage($personId, new ConsentForm(), null, Response::HTTP_OK);
    }

    /** `PUT /crm/v1/consents/{personId}/{purpose}/{channel}`: given from now on the terms of the form. */
    #[Route('/crm/persons/{personId}/consents', name: 'crm_consent_give', requirements: ['personId' => self::UUID], methods: ['POST'])]
    public function giveConsent(Request $request, string $personId): Response
    {
        $this->checkToken($request, self::CONSENT);
        $form = ConsentForm::submitted($request->request);
        if ($form->purpose === '' || $form->channel === '') {
            return $this->consentsPage($personId, $form, 'A consent is given for a purpose and through a channel.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        try {
            $terms = $form->terms($this->timeZone);
        } catch (NotAMoment $notAMoment) {
            return $this->consentsPage($personId, $form, $notAMoment->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        try {
            $this->modules->put('crm', '/crm/v1/consents/' . $personId . $form->path(), $terms);
        } catch (ModuleRefused $refusal) {
            return $this->consentsPage($personId, $form, self::refusedInForm($refusal, 'CRM refused the consent: '), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->redirect('crm_consents', ['personId' => $personId]);
    }

    /** `DELETE /crm/v1/consents/{personId}/{purpose}/{channel}`: withdrawn from now; its history stays. */
    #[Route('/crm/persons/{personId}/consents/{purpose}/{channel}/withdrawal', name: 'crm_consent_withdraw', requirements: ['personId' => self::UUID, 'purpose' => self::WORD, 'channel' => self::WORD], methods: ['POST'])]
    public function withdrawConsent(Request $request, string $personId, string $purpose, string $channel): Response
    {
        $this->checkToken($request, self::CONSENT);
        try {
            $this->modules->delete('crm', '/crm/v1/consents/' . $personId . '/' . rawurlencode($purpose) . '/' . rawurlencode($channel));
        } catch (ModuleRefused $refusal) {
            $this->refusedOnThePage($request, $refusal, 'CRM refused the withdrawal: ');
        }

        return $this->redirect('crm_consents', ['personId' => $personId]);
    }

    /**
     * What CRM refuses in a form (`400`, `409`, `422`) shows in it; any other refusal is the page's.
     *
     * @throws ModuleRefused
     */
    private static function refusedInForm(ModuleRefused $refusal, string $refusedAs): string
    {
        if (!\in_array($refusal->status, [Response::HTTP_BAD_REQUEST, Response::HTTP_CONFLICT, Response::HTTP_UNPROCESSABLE_ENTITY], true)) {
            throw $refusal;
        }

        return $refusedAs . self::detail($refusal);
    }

    /**
     * What CRM refuses in a change (`409`, `422`) shows on the page it was asked from; any other refusal is the page's.
     *
     * @throws ModuleRefused
     */
    private function refusedOnThePage(Request $request, ModuleRefused $refusal, string $refusedAs): void
    {
        if (!\in_array($refusal->status, [Response::HTTP_CONFLICT, Response::HTTP_UNPROCESSABLE_ENTITY], true)) {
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

    private function checkToken(Request $request, string $id): void
    {
        if (!$this->csrf->isTokenValid(new CsrfToken($id, $request->request->getString('_csrf_token')))) {
            throw new BadRequestHttpException('The form is not the demo\'s own, or has expired');
        }
    }

    /** @param array<string, string> $parameters */
    private function redirect(string $route, array $parameters): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate($route, $parameters), Response::HTTP_SEE_OTHER);
    }

    private function interactionForm(InteractionForm $form, ?string $refused, int $status): Response
    {
        return new Response($this->twig->render('crm/new-interaction.html.twig', ['form' => $form, 'refused' => $refused, 'csrf' => self::RECORD]), $status);
    }

    private function consentsPage(string $personId, ConsentForm $form, ?string $refused, int $status): Response
    {
        return new Response($this->twig->render('crm/consents.html.twig', [
            'personId' => $personId,
            'consents' => $this->modules->get('crm', '/crm/v1/consents/' . $personId)['consents'] ?? [],
            'form' => $form,
            'legalBases' => ConsentForm::LEGAL_BASES,
            'refused' => $refused,
            'csrf' => self::CONSENT,
        ]), $status);
    }
}
