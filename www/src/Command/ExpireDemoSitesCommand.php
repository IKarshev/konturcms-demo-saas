<?php

namespace App\Command;

use App\Demo\Deployment;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand(name: 'app:demo:expire', description: 'Stop expired demo sites and release their domains.')]
final class ExpireDemoSitesCommand
{
    public function __construct(
        private readonly Deployment $deployment,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(int:DEMO_POLL_SECONDS)%')]
        private readonly int $pollSeconds,
    ) {
    }

    public function __invoke(#[Option(description: 'Run continuously.')] bool $watch = false): int
    {
        do {
            try {
                $this->deployment->expireDue();
            } catch (\Throwable $exception) {
                $this->logger->error('Could not read the demo expiration queue.', ['exception' => $exception]);
                if (!$watch) {
                    throw $exception;
                }
            }

            if ($watch) {
                sleep(max(1, $this->pollSeconds));
            }
        } while ($watch);

        return Command::SUCCESS;
    }
}
