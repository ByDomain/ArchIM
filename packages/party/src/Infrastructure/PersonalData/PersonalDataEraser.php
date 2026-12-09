<?php

declare(strict_types=1);

namespace ArchIM\Party\Infrastructure\PersonalData;

use ArchIM\Party\Address\EraseAddresses;
use ArchIM\Party\Event\PersonalDataErased;
use ArchIM\PersonalData\PersonalDataKeys;
use Ecotone\Messaging\Attribute\Parameter\Reference;
use Ecotone\Modelling\Attribute\EventHandler;
use Ecotone\Modelling\CommandBus;

/**
 * Completes an erasure in the same transaction: the person's addresses are removed, then the person's key is
 * forgotten, which makes the personal data in every earlier event of the person unreadable. If anything fails, nothing
 * is erased and the request can be repeated.
 */
final class PersonalDataEraser
{
    #[EventHandler(endpointId: 'party.personal_data.eraser')]
    public function erase(PersonalDataErased $event, #[Reference] CommandBus $commandBus, #[Reference(PartyPersonalDataKeys::SERVICE)] PersonalDataKeys $keys): void
    {
        $commandBus->sendWithRouting(EraseAddresses::ROUTING_KEY, new EraseAddresses($event->partyId, $event->erasedAt));
        $keys->forget($event->partyId);
    }
}
