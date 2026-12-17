<?php

declare(strict_types=1);

namespace ArchIM\DemoApp\Http;

use ArchIM\DemoApp\Crm\ConversionForm;
use ArchIM\DemoApp\Crm\LeadForm;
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
 * CRM's leads, on its HTTP API: every lead (of a status, when asked) with the form capturing one under an id the demo
 * chooses when it shows it, and a lead with qualifying, disqualifying and converting it into a party with an
 * opportunity.
 */
final readonly class LeadsController
{
    private const string UUID = '[0-9a-fA-F-]{36}';

    private const array STATUSES = ['captured', 'qualified', 'disqualified', 'converting', 'converted'];

    private const string CAPTURE = 'capture-lead';

    private const string CHANGE = 'change-lead';

    public function __construct(
        private Modules $modules,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private CsrfTokenManagerInterface $csrf,
        private ClockInterface $clock,
        private string $timeZone,
    ) {}

    /** `GET /crm/v1/leads`: in the order captured, of the status asked for, and the form capturing one. */
    #[Route('/crm/leads', name: 'crm_leads', methods: ['GET'])]
    public function leads(Request $request): Response
    {
        return $this->leadsPage($request->query->getString('status'), LeadForm::new(), null, Response::HTTP_OK);
    }

    /**
     * `PUT /crm/v1/leads/{leadId}` under the id the form was shown with: sent again, it answers the lead as it is.
     * CRM's refusal shows in the form, under the same id.
     */
    #[Route('/crm/leads', name: 'crm_lead_capture', methods: ['POST'])]
    public function capture(Request $request): Response
    {
        $this->checkToken($request, self::CAPTURE);
        $form = LeadForm::submitted($request->request);
        if (!Uuid::isValid($form->leadId)) {
            throw new BadRequestHttpException('The form names no id of the lead to capture');
        }
        try {
            $this->modules->put('crm', '/crm/v1/leads/' . $form->leadId, $form->lead());
        } catch (ModuleRefused $refusal) {
            return $this->leadsPage('', $form, Refusals::inForm($refusal, 'CRM refused the lead: '), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->toLead($form->leadId);
    }

    #[Route('/crm/leads/{leadId}', name: 'crm_lead', requirements: ['leadId' => self::UUID], methods: ['GET'])]
    public function lead(string $leadId): Response
    {
        return $this->leadPage($leadId, ConversionForm::new($this->today()), null, Response::HTTP_OK);
    }

    /** `PUT /crm/v1/leads/{leadId}/qualification`. */
    #[Route('/crm/leads/{leadId}/qualification', name: 'crm_lead_qualify', requirements: ['leadId' => self::UUID], methods: ['POST'])]
    public function qualify(Request $request, string $leadId): Response
    {
        $this->checkToken($request, self::CHANGE);
        try {
            $this->modules->put('crm', '/crm/v1/leads/' . $leadId . '/qualification', []);
        } catch (ModuleRefused $refusal) {
            Refusals::onThePage($request, $refusal, 'CRM refused the qualification: ');
        }

        return $this->toLead($leadId);
    }

    /** `PUT /crm/v1/leads/{leadId}/disqualification`: for a reason. */
    #[Route('/crm/leads/{leadId}/disqualification', name: 'crm_lead_disqualify', requirements: ['leadId' => self::UUID], methods: ['POST'])]
    public function disqualify(Request $request, string $leadId): Response
    {
        $this->checkToken($request, self::CHANGE);
        try {
            $this->modules->put('crm', '/crm/v1/leads/' . $leadId . '/disqualification', ['reason' => trim($request->request->getString('reason'))]);
        } catch (ModuleRefused $refusal) {
            Refusals::onThePage($request, $refusal, 'CRM refused the disqualification: ', withWhatWasFilledIn: true);
        }

        return $this->toLead($leadId);
    }

    /**
     * `POST /crm/v1/leads/{leadId}/conversion`: into the party given at once, or into one Party registers, converting
     * until it answers. What CRM refuses shows in the form, on the lead's page.
     */
    #[Route('/crm/leads/{leadId}/conversion', name: 'crm_lead_convert', requirements: ['leadId' => self::UUID], methods: ['POST'])]
    public function convert(Request $request, string $leadId): Response
    {
        $this->checkToken($request, self::CHANGE);
        $form = ConversionForm::submitted($request->request);
        try {
            $this->modules->post('crm', '/crm/v1/leads/' . $leadId . '/conversion', $form->conversion());
        } catch (ModuleRefused $refusal) {
            return $this->leadPage($leadId, $form, Refusals::inForm($refusal, 'CRM refused the conversion: '), Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->toLead($leadId);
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

    private function toLead(string $leadId): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate('crm_lead', ['leadId' => $leadId]), Response::HTTP_SEE_OTHER);
    }

    private function leadsPage(string $status, LeadForm $form, ?string $refused, int $httpStatus): Response
    {
        $status = \in_array($status, self::STATUSES, true) ? $status : '';

        return new Response($this->twig->render('crm/leads.html.twig', [
            'status' => $status,
            'statuses' => self::STATUSES,
            'leads' => $this->modules->get('crm', '/crm/v1/leads', $status === '' ? [] : ['status' => $status])['leads'] ?? [],
            'form' => $form,
            'refused' => $refused,
            'csrf' => self::CAPTURE,
        ]), $httpStatus);
    }

    private function leadPage(string $leadId, ConversionForm $form, ?string $refused, int $httpStatus): Response
    {
        return new Response($this->twig->render('crm/lead.html.twig', [
            'lead' => $this->modules->get('crm', '/crm/v1/leads/' . $leadId),
            'form' => $form,
            'refused' => $refused,
            'csrf' => self::CHANGE,
        ]), $httpStatus);
    }
}
