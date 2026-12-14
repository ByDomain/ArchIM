<?php

declare(strict_types=1);

namespace ArchIM\CrmSymfonyBundle\Migrations;

use ArchIM\Crm\Infrastructure\CrmAssembly;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * CRM's tables read before their events or projections may have run: its keys of personal data, the parties it knows
 * from Party, and the read models of interactions, consents, opportunities and leads (`CrmAssembly::schemaSql()`,
 * idempotent). The kernel's Ecotone tables are created by `ecotone:migration:database:setup --initialize`.
 *
 * A new deployment runs the whole list as it is now; a later change of these tables is one more idempotent statement
 * in `schemaSql()` and a migration of its own running it, for deployments where this one has already run.
 */
final class Version20261215120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'CRM: keys of personal data, known parties, timelines, consents, opportunities and leads';
    }

    public function up(Schema $schema): void
    {
        foreach (new CrmAssembly()->schemaSql() as $statement) {
            $this->addSql($statement);
        }
    }
}
