<?php

declare(strict_types=1);

namespace ArchIM\ProductSymfonyBundle\Migrations;

use ArchIM\Product\Infrastructure\ProductAssembly;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Product's tables that its first command may read before any projection ran: the published versions and the
 * relationships, read by the relationships' defining policies (`ProductAssembly::schemaSql()`, idempotent). The
 * kernel's Ecotone tables are created by `ecotone:migration:database:setup --initialize`.
 *
 * A new deployment runs the whole list as it is now; a later change of these tables is one more idempotent statement
 * in `schemaSql()` and a migration of its own running it, for deployments where this one has already run.
 */
final class Version20261212000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Product: published versions and relationships';
    }

    public function up(Schema $schema): void
    {
        foreach (new ProductAssembly()->schemaSql() as $statement) {
            $this->addSql($statement);
        }
    }
}
