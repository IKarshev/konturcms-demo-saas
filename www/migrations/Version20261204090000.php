<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Keep the Bitrix24 deal ID to send the provisioned demo URL.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE leads ADD bitrix24_deal_id INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE leads DROP bitrix24_deal_id');
    }
}
