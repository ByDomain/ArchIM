<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Http;

use ArchIM\Crm\Lead\LeadStatus;
use ArchIM\Crm\PublishedLanguage\Command\CaptureLead;
use ArchIM\Crm\PublishedLanguage\Command\ConvertLead;
use ArchIM\Crm\PublishedLanguage\Command\ConvertLeadToKnownParty;
use ArchIM\Crm\PublishedLanguage\Command\DisqualifyLead;
use ArchIM\Crm\PublishedLanguage\Command\EraseLeadPersonalData;
use ArchIM\Crm\PublishedLanguage\Command\QualifyLead;
use ArchIM\Crm\PublishedLanguage\LeadGateway;
use ArchIM\Crm\ReadModel\CrmQueriesGateway;
use ArchIM\Crm\ReadModel\FindLeads;
use ArchIM\Crm\ReadModel\LeadRecord;
use ArchIM\CrmSymfonyBundle\Security\CrmPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\Conflict;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Leads over HTTP, under ids clients choose: captured by the first `PUT` with their prospect, which never changes;
 * qualified or disqualified; converted once into a party with an opportunity, either a party Party registers for the
 * lead (accepted, `202`, until Party answers) or one CRM knows already (`200`); their personal data erased.
 */
final readonly class LeadsController
{
    public function __construct(
        private LeadGateway $gateway,
        private CrmQueriesGateway $queries,
        private CrmRequests $requests,
        private UrlGeneratorInterface $urls,
    ) {}

    /** `GET /crm/v1/leads/{leadId}`: the lead as it is now. */
    #[IsGranted(CrmPermissions::VIEW)]
    public function lead(string $leadId): JsonResponse
    {
        return new JsonResponse(SalesJson::lead($this->requests->existingLead($leadId)));
    }

    /** `GET /crm/v1/leads`: every lead, in the order they were captured; of one `status` when given. */
    #[IsGranted(CrmPermissions::VIEW)]
    public function leads(Request $request): JsonResponse
    {
        $status = JsonBody::ofQuery($request)->optionalString('status');
        $find = new FindLeads($status === null ? null : LeadStatus::tryFrom($status) ?? throw new MalformedRequest(\sprintf('"%s" is not a status of a lead: %s', $status, implode(', ', array_map(static fn(LeadStatus $status): string => $status->value, LeadStatus::cases())))));

        return new JsonResponse(SalesJson::leads($this->queries->leads($find)));
    }

    /** `PUT /crm/v1/leads/{leadId}`: a lead captured with its `prospect`; the same prospect again captures nothing. */
    #[IsGranted(CrmPermissions::SELL)]
    public function put(string $leadId, Request $request): JsonResponse
    {
        $id = CrmRequests::leadId($leadId, static fn(): MalformedRequest => new MalformedRequest(\sprintf('A lead id is a UUID, not %s', $leadId)));
        $prospect = SalesJson::prospect(JsonBody::of($request));
        $now = $this->requests->now();

        $existing = ConcurrentChange::retried(function () use ($id, $prospect, $now): ?LeadRecord {
            $existing = $this->queries->lead($id);
            if ($existing === null) {
                $this->gateway->capture(new CaptureLead($id, $prospect, $now));

                return null;
            }
            if (SalesJson::prospectErased($existing)) {
                throw new Conflict(\sprintf('Lead %s: the personal data of its prospect was erased, and is not given again', $id));
            }
            if (!SalesJson::sameProspect($existing, $prospect)) {
                throw new Conflict(\sprintf('Lead %s was captured with another prospect; the prospect of a lead never changes', $id));
            }

            return $existing;
        });

        return new JsonResponse(
            SalesJson::lead($this->requests->existingLead((string) $id)),
            $existing === null ? Response::HTTP_CREATED : Response::HTTP_OK,
            $existing === null ? ['Location' => $this->urls->generate(CrmRoutes::LEAD, ['leadId' => (string) $id])] : [],
        );
    }

    /** `PUT /crm/v1/leads/{leadId}/qualification`: qualified; again, nothing changes. */
    #[IsGranted(CrmPermissions::SELL)]
    public function qualify(string $leadId): Response
    {
        $id = $this->requests->existingLead($leadId)->leadId;
        ConcurrentChange::retried(fn() => $this->gateway->qualify(new QualifyLead($id, $this->requests->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** `PUT /crm/v1/leads/{leadId}/disqualification`: disqualified for `reason`; the same again changes nothing. */
    #[IsGranted(CrmPermissions::SELL)]
    public function disqualify(string $leadId, Request $request): Response
    {
        $id = $this->requests->existingLead($leadId)->leadId;
        $reason = SalesJson::disqualificationReason(JsonBody::of($request));
        ConcurrentChange::retried(fn() => $this->gateway->disqualify(new DisqualifyLead($id, $reason, $this->requests->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * `POST /crm/v1/leads/{leadId}/conversion`: a qualified lead converted, with the `opportunity` it opens, into the
     * `party` given, one CRM knows (`200`, converted), or else into a party Party registers for it from its prospect
     * (`202`, converting until Party answers). Not repeated: a lead converting or converted is converted no more.
     */
    #[IsGranted(CrmPermissions::SELL)]
    public function convert(string $leadId, Request $request): JsonResponse
    {
        $id = $this->requests->existingLead($leadId)->leadId;
        $body = JsonBody::of($request);
        $party = $body->optionalString('party');
        $party = $party === null ? null : CrmJson::party($party, 'party');
        $opportunity = SalesJson::proposedOpportunity($body);
        $now = $this->requests->now();

        ConcurrentChange::retried(fn() => $party === null
            ? $this->gateway->convert(new ConvertLead($id, $opportunity, $now))
            : $this->gateway->convertToKnownParty(new ConvertLeadToKnownParty($id, $party, $opportunity, $now)));
        $lead = $this->requests->existingLead((string) $id);

        return new JsonResponse(SalesJson::lead($lead), $lead->status === LeadStatus::Converted ? Response::HTTP_OK : Response::HTTP_ACCEPTED);
    }

    /** `DELETE /crm/v1/leads/{leadId}/personal-data`: the prospect's data erased; again, nothing changes. */
    #[IsGranted(CrmPermissions::ERASE)]
    public function erase(string $leadId): Response
    {
        $id = $this->requests->existingLead($leadId)->leadId;
        ConcurrentChange::retried(fn() => $this->gateway->erasePersonalData(new EraseLeadPersonalData($id, $this->requests->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
