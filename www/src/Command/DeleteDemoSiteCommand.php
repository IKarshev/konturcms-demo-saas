<?php

namespace App\Command;

use App\Demo\Deployment;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:demo:delete', description: 'Delete a demo by its ID or domain, including its database, DB user, container and storage.')]
final readonly class DeleteDemoSiteCommand
{
    public function __construct(private Deployment $deployment) {}

    public function __invoke(#[Argument(description: 'Demo reservation ID or domain.')] string $site, SymfonyStyle $io): int
    {
        $this->deployment->delete($site);
        $io->success('Demo resources deleted.');
        return 0;
    }
}
