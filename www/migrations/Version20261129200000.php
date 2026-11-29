<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store demo expiration deadlines in the deployment registry.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $manager = $this->connection->createSchemaManager();
        $original = $manager->introspectTable('demo_sites');
        $updated = clone $original;
        if (!$updated->hasColumn('expires_at')) {
            $updated->addColumn('expires_at', Types::DATETIME_IMMUTABLE, ['notnull' => false]);
        }
        if (!$updated->hasIndex('demo_sites_expires_at_idx')) {
            $updated->addIndex(['expires_at'], 'demo_sites_expires_at_idx');
        }

        $diff = $manager->createComparator()->compareTables($original, $updated);
        foreach ($this->connection->getDatabasePlatform()->getAlterTableSQL($diff) as $sql) {
            $this->addSql($sql);
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Removing expiration deadlines would change active demo lifetimes.');
    }
}
