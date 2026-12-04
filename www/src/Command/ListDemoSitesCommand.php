<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:demo:list', description: 'List demo sites and their status.')]
final readonly class ListDemoSitesCommand
{
    public function __construct(private Connection $connection) {}

    public function __invoke(SymfonyStyle $io): int
    {
        $rows = $this->connection->fetchAllAssociative('SELECT id, domain, status, expires_at FROM demo_sites ORDER BY created_at DESC');
        $io->table(['ID', 'Domain', 'Status', 'Expires at'], array_map('array_values', $rows));
        return 0;
    }
}
