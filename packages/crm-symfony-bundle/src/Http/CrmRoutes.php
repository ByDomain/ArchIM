<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Http;

/** Names of the routes of CRM's HTTP API, defined in `config/routes.php`. */
final class CrmRoutes
{
    public const string PREFIX = '/crm/v1';
    public const string INTERACTION = 'archim_crm_interaction';
    public const string OPPORTUNITY = 'archim_crm_opportunity';
    public const string LEAD = 'archim_crm_lead';
}
