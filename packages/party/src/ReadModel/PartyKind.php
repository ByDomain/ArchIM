<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Party\ReadModel;

enum PartyKind: string
{
    case PERSON = 'person';
    case ORGANIZATION = 'organization';
}
