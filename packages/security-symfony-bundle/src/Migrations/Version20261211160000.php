<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\Migrations;

use ArchIM\SecuritySymfonyBundle\Ecotone\AccessEvents;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261211160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Security: the kernel\'s projection of Access\'s accounts, grants and roles';
    }

    public function up(Schema $schema): void
    {
        foreach (AccessEvents::schemaSql() as $statement) {
            $this->addSql($statement);
        }
    }
}
