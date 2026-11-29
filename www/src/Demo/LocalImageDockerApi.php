<?php

namespace App\Demo;

use Utopia\Orchestration\Adapter\DockerAPI;
use Utopia\Orchestration\Exception\Orchestration as OrchestrationException;

final class LocalImageDockerApi extends DockerAPI
{
    public function pull(string $image): bool
    {
        // Docker login credentials belong to the host CLI and its credential helper.
        throw new OrchestrationException(sprintf('Demo image "%s" is missing. Pull it from the Docker host first.', $image));
    }
}
