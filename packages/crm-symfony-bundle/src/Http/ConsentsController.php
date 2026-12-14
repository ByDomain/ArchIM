<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Http;

use ArchIM\Crm\PublishedLanguage\Command\GiveConsent;
use ArchIM\Crm\PublishedLanguage\Command\WithdrawConsent;
use ArchIM\Crm\PublishedLanguage\ConsentGateway;
use ArchIM\Crm\ReadModel\CrmQueriesGateway;
use ArchIM\Crm\ReadModel\MayCommunicate;
use ArchIM\CrmSymfonyBundle\Security\CrmPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The consents of a person, one per purpose and channel, with their whole history: given, given again on other terms,
 * withdrawn (from now: a withdrawal never works backwards) and given again.
 */
final readonly class ConsentsController
{
    public function __construct(
        private ConsentGateway $gateway,
        private CrmQueriesGateway $queries,
        private CrmRequests $requests,
    ) {}

    /** `GET /crm/v1/consents/{personId}`: every consent of the person as it was given, each ended or not. */
    #[IsGranted(CrmPermissions::VIEW)]
    public function consents(string $personId): JsonResponse
    {
        $person = CrmRequests::party($personId);

        return new JsonResponse(CrmJson::consents($person, $this->queries->consentsOf($person)));
    }

    /** `GET /crm/v1/consents/{personId}/{purpose}/{channel}`: whether communication is allowed at `validAt`, now unless given. */
    #[IsGranted(CrmPermissions::VIEW)]
    public function inForce(string $personId, string $purpose, string $channel, Request $request): JsonResponse
    {
        $person = CrmRequests::party($personId);
        $for = CrmJson::purpose($purpose);
        $through = CrmJson::channel($channel);
        $at = JsonBody::ofQuery($request)->optionalMoment('validAt') ?? $this->requests->now();

        return new JsonResponse(CrmJson::inForce($person, $for, $through, $at, $this->queries->consentInForce(new MayCommunicate($person, $for, $through, $at))));
    }

    /**
     * `PUT /crm/v1/consents/{personId}/{purpose}/{channel}`: the person allows communication on the terms: a
     * `legalBasis`, `validFrom` (now unless given) and `validUntil`, and a `source`. The same terms again change nothing.
     */
    #[IsGranted(CrmPermissions::EDIT)]
    public function give(string $personId, string $purpose, string $channel, Request $request): Response
    {
        $person = CrmRequests::party($personId);
        $for = CrmJson::purpose($purpose);
        $through = CrmJson::channel($channel);
        $now = $this->requests->now();
        $terms = CrmJson::termsOf(JsonBody::of($request), $now);
        ConcurrentChange::retried(fn() => $this->gateway->give(new GiveConsent($person, $for, $through, $terms, $now)));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** `DELETE /crm/v1/consents/{personId}/{purpose}/{channel}`: withdrawn from now; again, nothing changes. */
    #[IsGranted(CrmPermissions::EDIT)]
    public function withdraw(string $personId, string $purpose, string $channel): Response
    {
        $person = CrmRequests::party($personId);
        $for = CrmJson::purpose($purpose);
        $through = CrmJson::channel($channel);
        ConcurrentChange::retried(fn() => $this->gateway->withdraw(new WithdrawConsent($person, $for, $through, $this->requests->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
