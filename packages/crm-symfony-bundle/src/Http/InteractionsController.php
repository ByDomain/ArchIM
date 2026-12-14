<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Http;

use ArchIM\Crm\PublishedLanguage\Command\AmendInteraction;
use ArchIM\Crm\PublishedLanguage\Command\RecordInteraction;
use ArchIM\Crm\PublishedLanguage\Command\RetractInteraction;
use ArchIM\Crm\PublishedLanguage\InteractionGateway;
use ArchIM\Crm\ReadModel\CrmQueriesGateway;
use ArchIM\Crm\ReadModel\FindTimeline;
use ArchIM\Crm\ReadModel\InteractionRecord;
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
 * Interactions under ids clients choose, and the timeline of a party. The first `PUT` records an interaction, every
 * later one amends its whole content; whom it is about never changes, and the same content again records nothing. One
 * recorded by mistake is retracted: it leaves the timelines, and stays readable as retracted.
 */
final readonly class InteractionsController
{
    private const int MAX_LIMIT = 500;

    public function __construct(
        private InteractionGateway $gateway,
        private CrmQueriesGateway $queries,
        private CrmRequests $requests,
        private UrlGeneratorInterface $urls,
    ) {}

    /** `GET /crm/v1/interactions/{interactionId}`: the interaction as it is now, retracted too. */
    #[IsGranted(CrmPermissions::VIEW)]
    public function interaction(string $interactionId): JsonResponse
    {
        return new JsonResponse(CrmJson::interaction($this->requests->existing($interactionId)));
    }

    /**
     * `PUT /crm/v1/interactions/{interactionId}`: an interaction about `about`, of a `kind`, that happened at
     * `occurredAt`, with other `participants` in their roles, a `subject` and `notes`; recorded, or its content amended.
     */
    #[IsGranted(CrmPermissions::EDIT)]
    public function put(string $interactionId, Request $request): JsonResponse
    {
        $id = CrmRequests::interactionId($interactionId, static fn(): MalformedRequest => new MalformedRequest(\sprintf('An interaction id is a UUID, not %s', $interactionId)));
        $body = JsonBody::of($request);
        $about = CrmJson::party($body->string('about'), 'about');
        $content = CrmJson::contentOf($body);
        $now = $this->requests->now();

        // decided anew at every attempt: an interaction another request recorded meanwhile is amended instead
        $existing = ConcurrentChange::retried(function () use ($id, $about, $content, $now): ?InteractionRecord {
            $existing = $this->queries->interaction($id);
            if ($existing === null) {
                $this->gateway->record(new RecordInteraction($id, $about, $content, $now));

                return null;
            }
            if (!$existing->interaction->about->equals($about)) {
                throw new Conflict(\sprintf('Interaction %s is about %s; whom an interaction is about never changes', $id, $existing->interaction->about));
            }
            if ($existing->retracted || !CrmJson::sameContent($existing->interaction, $content)) {
                $this->gateway->amend(new AmendInteraction($id, $content, $now));
            }

            return $existing;
        });

        return new JsonResponse(
            CrmJson::interaction($this->requests->existing((string) $id)),
            $existing === null ? Response::HTTP_CREATED : Response::HTTP_OK,
            $existing === null ? ['Location' => $this->urls->generate(CrmRoutes::INTERACTION, ['interactionId' => (string) $id])] : [],
        );
    }

    /** `DELETE /crm/v1/interactions/{interactionId}`: retracted, as recorded by mistake; again, nothing changes. */
    #[IsGranted(CrmPermissions::EDIT)]
    public function retract(string $interactionId): Response
    {
        $id = $this->requests->existing($interactionId)->interaction->interactionId;
        ConcurrentChange::retried(fn() => $this->gateway->retract(new RetractInteraction($id, $this->requests->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * `GET /crm/v1/parties/{partyId}/timeline`: what the party is about or took part in, latest first, `limit` of them
     * (50 unless given), those that happened before `before` when given.
     */
    #[IsGranted(CrmPermissions::VIEW)]
    public function timeline(string $partyId, Request $request): JsonResponse
    {
        $party = CrmRequests::party($partyId);
        $query = JsonBody::ofQuery($request);

        return new JsonResponse(CrmJson::timeline($party, $this->queries->timeline(new FindTimeline($party, self::limit($query->optionalString('limit')), $query->optionalMoment('before')))));
    }

    private static function limit(?string $limit): int
    {
        if ($limit === null) {
            return 50;
        }
        if (preg_match('/^[1-9][0-9]{0,2}$/', $limit) !== 1 || (int) $limit > self::MAX_LIMIT) {
            throw new MalformedRequest(\sprintf('limit must be a whole number from 1 to %d', self::MAX_LIMIT));
        }

        return (int) $limit;
    }
}
