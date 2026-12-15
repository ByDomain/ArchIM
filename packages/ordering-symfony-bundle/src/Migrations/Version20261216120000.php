<?php

declare(strict_types=1);

namespace ArchIM\OrderingSymfonyBundle\Migrations;

use ArchIM\Ordering\Infrastructure\OrderingAssembly;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ordering's table read before its projection may have run: the orders the queries across orders and the HTTP API
 * read (`OrderingAssembly::schemaSql()`, idempotent). The kernel's Ecotone tables, the event store's among them, are
 * created by `ecotone:migration:database:setup --initialize`.
 *
 * A new deployment runs the whole list as it is now; a later change of these tables is one more idempotent statement
 * in `schemaSql()` and a migration of its own running it, for deployments where this one has already run.
 */
final class Version20261216120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ordering: the orders';
    }

    public function up(Schema $schema): void
    {
        foreach (new OrderingAssembly()->schemaSql() as $statement) {
            $this->addSql($statement);
        }
    }
}
