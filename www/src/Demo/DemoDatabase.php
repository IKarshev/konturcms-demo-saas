<?php

namespace App\Demo;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

final class DemoDatabase
{
    public function __construct(private readonly Connection $connection)
    {
    }

    private function name(string $id): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new \InvalidArgumentException('Invalid demo reservation ID.');
        }

        return 'demo'.$id;
    }

    public function create(string $id): array
    {
        $name = $this->name($id);
        $password = bin2hex(random_bytes(32));
        // MySQL DDL implicitly commits. Keep it outside the reservation transaction.
        $db = DriverManager::getConnection($this->connection->getParams());
        try {
            $db->executeStatement("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $db->executeStatement("CREATE USER '$name'@'%' IDENTIFIED BY '$password'");
            $db->executeStatement("GRANT ALL PRIVILEGES ON `$name`.* TO '$name'@'%'");
        } finally {
            $db->close();
        }

        return [
            'DEMO_MYSQL_HOST' => $this->connection->getParams()['host'],
            'DEMO_MYSQL_DATABASE' => $name,
            'DEMO_MYSQL_USERNAME' => $name,
            'DEMO_MYSQL_PASSWORD' => $password,
        ];
    }

    public function remove(string $id): void
    {
        $name = $this->name($id);
        $db = DriverManager::getConnection($this->connection->getParams());
        try {
            $db->executeStatement("DROP USER IF EXISTS '$name'@'%'");
            $db->executeStatement("DROP DATABASE IF EXISTS `$name`");
        } finally {
            $db->close();
        }
    }
}
