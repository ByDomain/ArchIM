<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\ReadModel;

use ByDomain\ArchIM\Crm\PublishedLanguage\OpportunityId;
use ByDomain\ArchIM\Crm\PublishedLanguage\PartyId;
use Ecotone\Dbal\DbalTransaction\DbalTransaction;
use Ecotone\Messaging\Attribute\BusinessMethod;
use Ecotone\Messaging\Attribute\Parameter\Payload;

/**
 * The read side of CRM, answered by `Infrastructure\ReadModel\DbalCrmQueries` from its read models. Used by CRM's own
 * HTTP API; other modules keep their own projections of CRM's public events.
 */
#[DbalTransaction]
interface CrmQueriesGateway
{
    public const string TIMELINE = 'crm.read.timeline';
    public const string CONSENT_IN_FORCE = 'crm.read.consent_in_force';
    public const string CONSENTS = 'crm.read.consents';
    public const string OPPORTUNITY = 'crm.read.opportunity';
    public const string PIPELINE = 'crm.read.pipeline';
    public const string FORECAST = 'crm.read.forecast';
    public const string FORECAST_ACCURACY = 'crm.read.forecast_accuracy';

    /** @return list<TimelineEntry> latest first; retracted interactions are not on it */
    #[BusinessMethod(self::TIMELINE)]
    public function timeline(#[Payload] FindTimeline $query): array;

    /** The grant in force at the moment, or null when communication is not allowed. */
    #[BusinessMethod(self::CONSENT_IN_FORCE)]
    public function consentInForce(#[Payload] MayCommunicate $query): ?ConsentGrant;

    /**
     * Every grant of the person's consents, the whole history, by purpose, channel and when given.
     *
     * @return list<ConsentGrant>
     */
    #[BusinessMethod(self::CONSENTS)]
    public function consentsOf(#[Payload] PartyId $person): array;

    #[BusinessMethod(self::OPPORTUNITY)]
    public function opportunity(#[Payload] OpportunityId $opportunity): ?OpportunityRecord;

    /** @return list<OpportunityRecord> open, by the day they are expected to close */
    #[BusinessMethod(self::PIPELINE)]
    public function pipeline(#[Payload] FindPipeline $query): array;

    /** @return list<ForecastLine> one per currency */
    #[BusinessMethod(self::FORECAST)]
    public function forecast(#[Payload] Forecast $query): array;

    /**
     * The opportunities closed from `from` to `until` (days included), each against its plans.
     *
     * @return list<ForecastAccuracy>
     */
    #[BusinessMethod(self::FORECAST_ACCURACY)]
    public function forecastAccuracy(#[Payload] Forecast $query): array;
}
