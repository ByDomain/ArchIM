<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Http;

use ArchIM\Crm\PublishedLanguage\Command\LinkInteraction;
use ArchIM\Crm\PublishedLanguage\Command\LoseOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\MoveOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\OpenOpportunity;
use ArchIM\Crm\PublishedLanguage\Command\ReviseOpportunityPlan;
use ArchIM\Crm\PublishedLanguage\Command\WinOpportunity;
use ArchIM\Crm\PublishedLanguage\OpportunityGateway;
use ArchIM\Crm\ReadModel\CrmQueriesGateway;
use ArchIM\Crm\ReadModel\FindPipeline;
use ArchIM\Crm\ReadModel\Forecast;
use ArchIM\Crm\ReadModel\OpportunityRecord;
use ArchIM\CrmSymfonyBundle\Security\CrmPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\Conflict;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Opportunities over HTTP, under ids clients choose: the first `PUT` opens one, every later one moves it to the stage
 * sent and revises its plan to the one sent; whom it is with and its title never change. It is won or lost once, and
 * the interactions with its party are linked to it. The open ones, the forecast of a period and how accurate the
 * plans of the ones closed in it were are read.
 */
final readonly class OpportunitiesController
{
    public function __construct(
        private OpportunityGateway $gateway,
        private CrmQueriesGateway $queries,
        private CrmRequests $requests,
        private UrlGeneratorInterface $urls,
    ) {}

    /** `GET /crm/v1/opportunities/{opportunityId}`: the opportunity as it is now, closed too. */
    #[IsGranted(CrmPermissions::VIEW)]
    public function opportunity(string $opportunityId): JsonResponse
    {
        return new JsonResponse(SalesJson::opportunity($this->requests->existingOpportunity($opportunityId)));
    }

    /**
     * `PUT /crm/v1/opportunities/{opportunityId}`: an opportunity with `party`, titled `title`, at `stage`, with a
     * `plan`; opened, or moved and its plan revised. A plan carrying a next step erased with the person is a step given
     * again; a title erased with the person is not sent again, and never compared.
     */
    #[IsGranted(CrmPermissions::SELL)]
    public function put(string $opportunityId, Request $request): JsonResponse
    {
        $id = CrmRequests::opportunityId($opportunityId, static fn(): MalformedRequest => new MalformedRequest(\sprintf('An opportunity id is a UUID, not %s', $opportunityId)));
        $body = JsonBody::of($request);
        $party = CrmJson::party($body->string('party'), 'party');
        $title = SalesJson::title($body);
        $stage = SalesJson::stage($body);
        $plan = SalesJson::plan($body);
        $now = $this->requests->now();

        // decided anew at every attempt: an opportunity another request opened meanwhile is moved and revised instead
        $existing = ConcurrentChange::retried(function () use ($id, $party, $title, $stage, $plan, $now): ?OpportunityRecord {
            $existing = $this->queries->opportunity($id);
            if ($existing === null) {
                $this->gateway->open(new OpenOpportunity($id, $party, $title, $stage, $plan, $now));

                return null;
            }
            if (!$existing->party->equals($party)) {
                throw new Conflict(\sprintf('Opportunity %s is with %s; whom an opportunity is with never changes', $id, $existing->party));
            }
            if ($existing->title !== null && $existing->title !== $title->title) {
                throw new Conflict(\sprintf('Opportunity %s is titled "%s"; the title of an opportunity never changes', $id, $existing->title));
            }
            if ($existing->stage !== (string) $stage) {
                $this->gateway->move(new MoveOpportunity($id, $stage, $now));
            }
            if (!SalesJson::samePlan($existing, $plan)) {
                $this->gateway->revisePlan(new ReviseOpportunityPlan($id, $plan, $now));
            }

            return $existing;
        });

        return new JsonResponse(
            SalesJson::opportunity($this->requests->existingOpportunity((string) $id)),
            $existing === null ? Response::HTTP_CREATED : Response::HTTP_OK,
            $existing === null ? ['Location' => $this->urls->generate(CrmRoutes::OPPORTUNITY, ['opportunityId' => (string) $id])] : [],
        );
    }

    /** `PUT /crm/v1/opportunities/{opportunityId}/won`: won for `actualValue`; the same again changes nothing. */
    #[IsGranted(CrmPermissions::SELL)]
    public function win(string $opportunityId, Request $request): Response
    {
        $id = $this->requests->existingOpportunity($opportunityId)->opportunityId;
        $value = SalesJson::money(JsonBody::of($request), 'actualValue');
        ConcurrentChange::retried(fn() => $this->gateway->win(new WinOpportunity($id, $value, $this->requests->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** `PUT /crm/v1/opportunities/{opportunityId}/lost`: lost for `reason`; the same again changes nothing. */
    #[IsGranted(CrmPermissions::SELL)]
    public function lose(string $opportunityId, Request $request): Response
    {
        $id = $this->requests->existingOpportunity($opportunityId)->opportunityId;
        $reason = SalesJson::lossReason(JsonBody::of($request));
        ConcurrentChange::retried(fn() => $this->gateway->lose(new LoseOpportunity($id, $reason, $this->requests->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** `PUT /crm/v1/opportunities/{opportunityId}/interactions/{interactionId}`: an interaction with its party linked. */
    #[IsGranted(CrmPermissions::SELL)]
    public function link(string $opportunityId, string $interactionId): Response
    {
        $id = $this->requests->existingOpportunity($opportunityId)->opportunityId;
        $interaction = CrmRequests::interactionId($interactionId, static fn(): NotFoundHttpException => new NotFoundHttpException(\sprintf('Interaction %s does not exist', $interactionId)));
        ConcurrentChange::retried(fn() => $this->gateway->linkInteraction(new LinkInteraction($id, $interaction, $this->requests->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** `GET /crm/v1/opportunities`: the open ones, by the day they are expected to close; of one `party` when given. */
    #[IsGranted(CrmPermissions::VIEW)]
    public function pipeline(Request $request): JsonResponse
    {
        $party = JsonBody::ofQuery($request)->optionalString('party');

        return new JsonResponse(SalesJson::pipeline($this->queries->pipeline(new FindPipeline($party === null ? null : CrmJson::party($party, 'party')))));
    }

    /** `GET /crm/v1/forecast?from=…&until=…`: per currency, what the open ones expected to close then are worth, and weighted. */
    #[IsGranted(CrmPermissions::VIEW)]
    public function forecast(Request $request): JsonResponse
    {
        $period = self::period($request);

        return new JsonResponse(SalesJson::forecast($period->from, $period->until, $this->queries->forecast($period)));
    }

    /** `GET /crm/v1/forecast-accuracy?from=…&until=…`: the first and last plans of the ones closed then, against what happened. */
    #[IsGranted(CrmPermissions::VIEW)]
    public function forecastAccuracy(Request $request): JsonResponse
    {
        $period = self::period($request);

        return new JsonResponse(SalesJson::forecastAccuracy($period->from, $period->until, $this->queries->forecastAccuracy($period)));
    }

    private static function period(Request $request): Forecast
    {
        $query = JsonBody::ofQuery($request);

        return new Forecast(SalesJson::day($query, 'from'), SalesJson::day($query, 'until'));
    }
}
