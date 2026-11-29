<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129193000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the demo site registry, preserving existing installations.';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        if ($this->connection->createSchemaManager()->tablesExist(['demo_sites'])) {
            return;
        }

        $table = $schema->createTable('demo_sites');
        $table->addColumn('id', Types::STRING, ['length' => 32, 'fixed' => true]);
        $table->addColumn('domain', Types::STRING, ['length' => 253]);
        $table->addColumn('image', Types::STRING, ['length' => 255]);
        $table->addColumn('container_id', Types::STRING, ['length' => 64, 'fixed' => true, 'notnull' => false]);
        $table->addColumn('status', Types::ENUM, [
            'values' => ['provisioning', 'running', 'failed'],
            'default' => 'provisioning',
        ]);
        $table->addColumn('created_at', Types::DATETIME_IMMUTABLE, ['default' => 'CURRENT_TIMESTAMP']);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['domain'], 'domain');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The table may contain registrations made before this migration.');
    }
}
