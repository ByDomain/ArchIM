<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Crm\Infrastructure\PersonalData;

use ByDomain\ArchIM\Crm\Event\LeadConverted;
use ByDomain\ArchIM\Crm\Event\LeadPersonalDataErased;
use ByDomain\ArchIM\PersonalData\PersonalDataKeys;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\EventHandler;

/**
 * Forgets the key of a lead's prospect (ADR 0011), in the transaction of the change: when its personal data is erased,
 * and when the lead turns out to be a party CRM knows, whose data Party holds. A lead converted through Party keeps the
 * key: it is the key of the party it became, forgotten when Party erases that party (`CrmParties`).
 */
final class LeadPersonalData
{
    #[EventHandler(listenTo: LeadPersonalDataErased::NAME, endpointId: 'crm.lead.forget_erased')]
    public function erased(LeadPersonalDataErased $event, #[Reference] PersonalDataKeys $keys): void
    {
        $keys->forget($event->prospectId);
    }

    #[EventHandler(listenTo: LeadConverted::NAME, endpointId: 'crm.lead.forget_converted_to_known_party')]
    public function convertedToKnownParty(LeadConverted $event, #[Reference] PersonalDataKeys $keys): void
    {
        if (!$event->registered) {
            $keys->forget($event->leadId->partyItBecomes());
        }
    }
}
