<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Http;

use ArchIM\DemoApp\Crm\OpportunityForm;
use ArchIM\DemoApp\Modules\ModuleRefused;
use ArchIM\DemoApp\Modules\Modules;
use Psr\Clock\ClockInterface;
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
 * CRM's selling, on its HTTP API: the open opportunities (of a party, when asked), opening one under an id the demo
 * chooses when it shows the form, an opportunity with moving it and revising its plan, winning and losing it, and the
 * forecast of a period. Days are the demo's time zone's calendar days.
 */
final readonly class SalesController
{
    private const string UUID = '[0-9a-fA-F-]{36}';

    private const string OPEN = 'open-opportunity';

    private const string CHANGE = 'change-opportunity';

    public function __construct(
        private Modules $modules,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private CsrfTokenManagerInterface $csrf,
        private ClockInterface $clock,
        private string $timeZone,
    ) {}

    /** `GET /crm/v1/opportunities`: the open ones by the day they are expected to close, of a party when asked. */
    #[Route('/crm/opportunities', name: 'crm_opportunities', methods: ['GET'])]
    public function opportunities(Request $request): Response
    {
        $party = $request->query->getString('party');
        if ($party !== '' && !Uuid::isValid($party)) {
            throw new BadRequestHttpException('A party is named by its UUID');
        }

        return new Response($this->twig->render('crm/opportunities.html.twig', [
            'party' => $party,
            'opportunities' => $this->modules->get('crm', '/crm/v1/opportunities', $party === '' ? [] : ['party' => $party])['opportunities'] ?? [],
        ]));
    }

    #[Route('/crm/opportunities/new', name: 'crm_opportunity_new', methods: ['GET'])]
    public function new(Request $request): Response
    {
        return $this->form(OpportunityForm::new($request->query->getString('party'), $this->today()), null, Response::HTTP_OK);
    }

    /**
     * `PUT /crm/v1/opportunities/{opportunityId}` under the id the form was shown with: sent again, it answers the
     * opportunity as it is. CRM's refusal of what was asked shows in the form, under the same id.
     */
    #[Route('/crm/opportunities/new', name: 'crm_opportunity_open', methods: ['POST'])]
    public function open(Request $request): Response
    {
        $this->checkToken($request, self::OPEN);
        $form = OpportunityForm::submitted($request->request);
        if (!Uuid::isValid($form->opportunityId)) {
            throw new BadRequestHttpException('The form names no id of the opportunity to open');
        }
        try {
            $this->modules->put('crm', '/crm/v1/opportunities/' . $form->opportunityId, $form->opportunity());
        } catch (ModuleRefused $refusal) {
            return $this->form($form, Refusals::inForm($refusal, 'CRM refused the opportunity: '), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->toOpportunity($form->opportunityId);
    }

    #[Route('/crm/opportunities/{opportunityId}', name: 'crm_opportunity', requirements: ['opportunityId' => self::UUID], methods: ['GET'])]
    public function opportunity(string $opportunityId): Response
    {
        $opportunity = $this->modules->get('crm', '/crm/v1/opportunities/' . $opportunityId);

        return $this->opportunityPage($opportunity, OpportunityForm::of($opportunity), null, Response::HTTP_OK);
    }

    /**
     * `PUT /crm/v1/opportunities/{opportunityId}` of an opportunity open: moved to the stage and revised to the plan of
     * the form, with whom it is and its title as CRM gave them. What CRM refuses shows on its page, in the form.
     */
    #[Route('/crm/opportunities/{opportunityId}', name: 'crm_opportunity_revise', requirements: ['opportunityId' => self::UUID], methods: ['POST'])]
    public function revise(Request $request, string $opportunityId): Response
    {
        $this->checkToken($request, self::CHANGE);
        $opportunity = $this->modules->get('crm', '/crm/v1/opportunities/' . $opportunityId);
        $current = OpportunityForm::of($opportunity);
        $revised = OpportunityForm::submitted($request->request);
        $form = new OpportunityForm($opportunityId, $current->party, $current->title, $revised->stage, $revised->plan);
        try {
            $this->modules->put('crm', '/crm/v1/opportunities/' . $opportunityId, $form->opportunity());
        } catch (ModuleRefused $refusal) {
            return $this->opportunityPage($opportunity, $form, Refusals::inForm($refusal, 'CRM refused the revision: '), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->toOpportunity($opportunityId);
    }

    /** `PUT /crm/v1/opportunities/{opportunityId}/won`: for the value it was won for. */
    #[Route('/crm/opportunities/{opportunityId}/won', name: 'crm_opportunity_win', requirements: ['opportunityId' => self::UUID], methods: ['POST'])]
    public function win(Request $request, string $opportunityId): Response
    {
        $this->checkToken($request, self::CHANGE);

        return $this->close($request, $opportunityId, 'won', ['actualValue' => [
            'amount' => trim($request->request->getString('amount')),
            'currencyCode' => trim($request->request->getString('currencyCode')),
        ]], 'CRM refused to win it: ');
    }

    /** `PUT /crm/v1/opportunities/{opportunityId}/lost`: for a reason. */
    #[Route('/crm/opportunities/{opportunityId}/lost', name: 'crm_opportunity_lose', requirements: ['opportunityId' => self::UUID], methods: ['POST'])]
    public function lose(Request $request, string $opportunityId): Response
    {
        $this->checkToken($request, self::CHANGE);

        return $this->close($request, $opportunityId, 'lost', ['reason' => trim($request->request->getString('reason'))], 'CRM refused to lose it: ');
    }

    /**
     * `GET /crm/v1/forecast`: what the open opportunities expected to close from a day until another are worth, from
     * today for three months unless asked otherwise. CRM's refusal of the period shows on the page.
     */
    #[Route('/crm/forecast', name: 'crm_forecast', methods: ['GET'])]
    public function forecast(Request $request): Response
    {
        $today = $this->today();
        $from = trim($request->query->getString('from')) ?: $today->format('Y-m-d');
        $until = trim($request->query->getString('until')) ?: $today->modify('+3 months')->format('Y-m-d');
        try {
            $forecast = $this->modules->get('crm', '/crm/v1/forecast', ['from' => $from, 'until' => $until]);
            $refused = null;
        } catch (ModuleRefused $refusal) {
            [$forecast, $refused] = [[], Refusals::inForm($refusal, 'CRM refused the period: ')];
        }

        return new Response($this->twig->render('crm/forecast.html.twig', ['from' => $from, 'until' => $until, 'lines' => $forecast['lines'] ?? [], 'refused' => $refused]));
    }

    /**
     * Winning or losing an opportunity; what CRM refuses (a closed one closed otherwise, a value not of its form) shows
     * on its page.
     *
     * @param array<string, mixed> $body
     */
    private function close(Request $request, string $opportunityId, string $how, array $body, string $refusedAs): RedirectResponse
    {
        try {
            $this->modules->put('crm', '/crm/v1/opportunities/' . $opportunityId . '/' . $how, $body);
        } catch (ModuleRefused $refusal) {
            Refusals::onThePage($request, $refusal, $refusedAs, withWhatWasFilledIn: true);
        }

        return $this->toOpportunity($opportunityId);
    }

    private function today(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone($this->timeZone))->setTime(0, 0);
    }

    private function checkToken(Request $request, string $id): void
    {
        if (!$this->csrf->isTokenValid(new CsrfToken($id, $request->request->getString('_csrf_token')))) {
            throw new BadRequestHttpException('The form is not the demo\'s own, or has expired');
        }
    }

    private function toOpportunity(string $opportunityId): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate('crm_opportunity', ['opportunityId' => $opportunityId]), Response::HTTP_SEE_OTHER);
    }

    private function form(OpportunityForm $form, ?string $refused, int $status): Response
    {
        return new Response($this->twig->render('crm/new-opportunity.html.twig', ['form' => $form, 'refused' => $refused, 'csrf' => self::OPEN]), $status);
    }

    /** @param array<string, mixed> $opportunity */
    private function opportunityPage(array $opportunity, OpportunityForm $form, ?string $refused, int $status): Response
    {
        return new Response($this->twig->render('crm/opportunity.html.twig', [
            'opportunity' => $opportunity,
            'form' => $form,
            'refused' => $refused,
            'csrf' => self::CHANGE,
        ]), $status);
    }
}
