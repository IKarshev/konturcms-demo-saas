<?php

namespace App\Demo;

use Utopia\Orchestration\Adapter\DockerAPI;
use Utopia\Orchestration\Exception\Orchestration as OrchestrationException;

final class LocalImageDockerApi extends DockerAPI
{
    protected function call(string $url, string $method, $body = null, array $headers = [], int $timeout = -1): array
    {
        if ('POST' === $method && '/containers/create' === parse_url($url, PHP_URL_PATH)) {
            $config = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
            if (is_string($config['Entrypoint'] ?? null)) {
                $config['Entrypoint'] = [$config['Entrypoint']];
                $body = json_encode($config, JSON_THROW_ON_ERROR);
                $headers = ['Content-Type: application/json', 'Content-Length: '.strlen($body)];
            }
        }

        return parent::call($url, $method, $body, $headers, $timeout > 0 ? $timeout : 30);
    }

    public function removeStorage(string $id): void
    {
        $result = $this->call('http://localhost/volumes/kontur-demo-storage-'.rawurlencode($id), 'DELETE');
        if (!in_array($result['code'], [204, 404], true)) {
            throw new OrchestrationException('Could not remove demo storage: '.$result['response']);
        }
    }

    public function pull(string $image): bool
    {
        // Docker login credentials belong to the host CLI and its credential helper.
        throw new OrchestrationException(sprintf('Demo image "%s" is missing. Pull it from the Docker host first.', $image));
    }
}
