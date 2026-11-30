<?php

namespace App\Command;

use App\Auth\ApiToken;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:jwt:create', description: 'Create a Bearer JWT for the lead API.')]
final readonly class CreateApiTokenCommand
{
    public function __construct(private ApiToken $tokens) {}

    public function __invoke(OutputInterface $output, #[Option(description: 'Token lifetime in seconds.')] int $ttl = 86400): int
    {
        $output->writeln($this->tokens->create($ttl));
        return 0;
    }
}
