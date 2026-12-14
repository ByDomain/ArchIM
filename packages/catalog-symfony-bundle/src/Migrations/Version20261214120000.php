<?php

declare(strict_types=1);

namespace ArchIM\CatalogSymfonyBundle\Migrations;

use ArchIM\Catalog\Infrastructure\CatalogAssembly;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Catalog's tables that its first command or request may read before any projection ran or any event of another
 * module arrived: its records of Product's definitions and relationships, of Product attribution's links and of
 * Party's names, the entries and the category trees (`CatalogAssembly::schemaSql()`, idempotent). The kernel's Ecotone
 * tables are created by `ecotone:migration:database:setup --initialize`.
 *
 * A new deployment runs the whole list as it is now; a later change of these tables is one more idempotent statement
 * in `schemaSql()` and a migration of its own running it, for deployments where this one has already run.
 */
final class Version20261214120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catalog: records of definitions, relationships, links and parties, entries and category trees';
    }

    public function up(Schema $schema): void
    {
        foreach (new CatalogAssembly()->schemaSql() as $statement) {
            $this->addSql($statement);
        }
    }
}
