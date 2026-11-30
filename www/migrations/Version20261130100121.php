<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130100121 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record which demo was provisioned for each lead.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE leads ADD demo_id VARCHAR(32) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE leads DROP demo_id');
    }
}
