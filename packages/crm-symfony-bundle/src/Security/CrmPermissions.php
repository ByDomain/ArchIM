<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Security;

use ArchIM\SecuritySymfonyBundle\Catalogue\CataloguedPermission;
use ArchIM\SecuritySymfonyBundle\Catalogue\PermissionCatalogue;

/**
 * CRM's permissions, as its catalogue gives them to Access (ADR 0017), each held everywhere: no interaction, consent,
 * lead or opportunity is a resource a grant is scoped to. Its module is named `crm`, as Access names modules.
 */
final class CrmPermissions implements PermissionCatalogue
{
    public const string MODULE = 'crm';

    /** Read interactions and timelines, consents, leads, opportunities and forecasts. */
    public const string VIEW = 'crm.view';

    /** Record, amend and retract interactions; give and withdraw consents. */
    public const string EDIT = 'crm.edit';

    /** Capture, qualify, disqualify and convert leads; open, move, plan, win and lose opportunities. */
    public const string SELL = 'crm.sell';

    /** Erase the personal data of a lead not converted. */
    public const string ERASE = 'crm.erase';

    public function module(): string
    {
        return self::MODULE;
    }

    public function permissions(): array
    {
        return [
            new CataloguedPermission(self::VIEW, 'Read interactions, timelines, consents, leads, opportunities and forecasts', ['viewer', 'editor', 'administrator']),
            new CataloguedPermission(self::EDIT, 'Record, amend and retract interactions; give and withdraw consents', ['editor', 'administrator']),
            new CataloguedPermission(self::SELL, 'Work leads and opportunities: capture, qualify, convert, open, move, plan, win, lose', ['administrator']),
            new CataloguedPermission(self::ERASE, 'Erase the personal data of a lead', ['administrator']),
        ];
    }
}
