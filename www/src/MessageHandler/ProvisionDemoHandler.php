<?php

namespace App\MessageHandler;

use App\Demo\Deployment;
use App\Message\ProvisionDemo;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ProvisionDemoHandler
{
    public function __construct(private Deployment $deployment)
    {
    }

    public function __invoke(ProvisionDemo $message, int $leadId): void
    {
        $this->deployment->create($leadId);
    }
}
