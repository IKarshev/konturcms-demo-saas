<?php

namespace App\Demo;

use Utopia\Orchestration\Adapter\DockerAPI;
use Utopia\Orchestration\Exception\Orchestration as OrchestrationException;

final class LocalImageDockerApi extends DockerAPI
{
    protected function call(string $url, string $method, $body = null, array $headers = [], int $timeout = -1): array
    {
        return parent::call($url, $method, $body, $headers, $timeout > 0 ? $timeout : 30);
    }

    public function pull(string $image): bool
    {
        // Docker login credentials belong to the host CLI and its credential helper.
        throw new OrchestrationException(sprintf('Demo image "%s" is missing. Pull it from the Docker host first.', $image));
    }
}
