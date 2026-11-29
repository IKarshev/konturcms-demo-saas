<?php

namespace App\Demo;

use App\Entity\DemoSite;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Utopia\Orchestration\Adapter;
use Utopia\Orchestration\Orchestration;

final class Deployment
{
    private const DOMAINS = ['demo1.konturcms.local', 'demo2.konturcms.local', 'demo3.konturcms.local'];
    private const OWNER_LABEL = 'com.konturcms.demo.reservation';

    public function __construct(
        private readonly ManagerRegistry $doctrine,
        #[Autowire('%env(DEMO_DOCKER_NETWORK)%')]
        private readonly string $network,
        #[Autowire('%env(DEMO_IMAGE)%')]
        private readonly string $image,
        #[Autowire('%env(int:DEMO_HTTP_PORT)%')]
        private readonly int $port,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return array{id: string, domain: string, url: string, container_id: string}|null */
    public function create(): ?array
    {
        $manager = $this->doctrine->getManager();
        foreach (self::DOMAINS as $domain) {
            if (null !== $manager->getRepository(DemoSite::class)->findOneBy(['domain' => $domain])) {
                continue;
            }

            $site = new DemoSite($domain, $this->image);
            try {
                $manager->persist($site);
                $manager->flush();
            } catch (UniqueConstraintViolationException) {
                $manager = $this->doctrine->resetManager();

                continue;
            }

            return $this->start($site, $domain);
        }

        return null;
    }

    /** @return array{id: string, domain: string, url: string, container_id: string} */
    private function start(DemoSite $site, string $domain): array
    {
        $id = $site->getId();
        $name = 'konturcms-demo-'.str_replace('.', '-', $domain);
        $docker = new Orchestration(new LocalImageDockerApi());
        $labels = [
            self::OWNER_LABEL => $id,
            'traefik.enable' => 'true',
            'traefik.docker.network' => $this->network,
            "traefik.http.routers.$name.rule" => "Host(`$domain`)",
            "traefik.http.routers.$name.entrypoints" => 'http',
            "traefik.http.routers.$name.service" => $name,
            "traefik.http.routers.$name-tls.rule" => "Host(`$domain`)",
            "traefik.http.routers.$name-tls.entrypoints" => 'https',
            "traefik.http.routers.$name-tls.tls" => 'true',
            "traefik.http.routers.$name-tls.service" => $name,
            "traefik.http.services.$name.loadbalancer.server.port" => (string) $this->port,
        ];

        try {
            $container = $docker->run($this->image, $name, labels: $labels, network: $this->network, restart: Adapter::RESTART_UNLESS_STOPPED);
            $site->markRunning($container);
            $this->doctrine->getManager()->flush();
        } catch (\Throwable $exception) {
            $this->recover($docker, $id);

            throw $exception;
        }

        return ['id' => $id, 'domain' => $domain, 'url' => 'https://'.$domain, 'container_id' => $container];
    }

    private function recover(Orchestration $docker, string $id): void
    {
        // A failed flush can close the manager. Reload the durable reservation for cleanup.
        $manager = $this->doctrine->resetManager();
        try {
            foreach ($docker->list(['label' => self::OWNER_LABEL.'='.$id]) as $container) {
                if (!$docker->remove($container->getId(), true)) {
                    throw new \RuntimeException('Could not remove the failed demo container.');
                }
            }

            $site = $manager->find(DemoSite::class, $id);
            if (null !== $site) {
                $manager->remove($site);
                $manager->flush();
            }
        } catch (\Throwable $exception) {
            $this->logger->error('Could not release the demo reservation.', ['id' => $id, 'exception' => $exception]);

            try {
                $manager = $this->doctrine->resetManager();
                $site = $manager->find(DemoSite::class, $id);
                if (null !== $site) {
                    $site->markFailed();
                    $manager->flush();
                }
            } catch (\Throwable $exception) {
                $this->logger->error('Could not record the failed demo reservation.', ['id' => $id, 'exception' => $exception]);
            }
        }
    }
}
