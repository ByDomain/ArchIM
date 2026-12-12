<?php

declare(strict_types=1);

namespace ArchIM\ProductAttributionSymfonyBundle\Migrations;

use ArchIM\ProductAttribution\Infrastructure\ProductAttributionAssembly;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Product attribution's tables that its first command may read before any projection ran or any event of Product or
 * Party arrived: the links and its records of the published products, the compositions and the known parties, read by
 * the links' defining policies (`ProductAttributionAssembly::schemaSql()`, idempotent). The kernel's Ecotone tables
 * are created by `ecotone:migration:database:setup --initialize`.
 *
 * A new deployment runs the whole list as it is now; a later change of these tables is one more idempotent statement
 * in `schemaSql()` and a migration of its own running it, for deployments where this one has already run.
 */
final class Version20261212120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Product attribution: links, published products, compositions and known parties';
    }

    public function up(Schema $schema): void
    {
        foreach (new ProductAttributionAssembly()->schemaSql() as $statement) {
            $this->addSql($statement);
        }
    }
}
