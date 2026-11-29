<?php

namespace App\Demo;

use App\Entity\DemoSite;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Utopia\Orchestration\Adapter;
use Utopia\Orchestration\Orchestration;

final class Deployment
{
    private const OWNER_LABEL = 'com.konturcms.demo.reservation';

    public function __construct(
        private readonly ManagerRegistry $doctrine,
        #[Autowire('%env(DEMO_DOCKER_NETWORK)%')]
        private readonly string $network,
        #[Autowire('%env(DEMO_IMAGE)%')]
        private readonly string $image,
        #[Autowire('%env(int:DEMO_HTTP_PORT)%')]
        private readonly int $port,
        #[Autowire('%env(DEMO_BASE_DOMAIN)%')]
        private readonly string $baseDomain,
        #[Autowire('%env(int:DEMO_TTL_SECONDS)%')]
        private readonly int $ttlSeconds,
        #[Autowire('%env(DEMO_CERT_RESOLVER)%')]
        private readonly string $certResolver,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return array{id: string, domain: string, url: string, container_id: string, expires_at: string} */
    public function create(): array
    {
        $manager = $this->doctrine->getManager();
        for ($number = 1; ; ++$number) {
            $domain = sprintf('demo%d.%s', $number, $this->baseDomain);
            if (null !== $manager->getRepository(DemoSite::class)->findOneBy(['domain' => $domain])) {
                continue;
            }

            $site = new DemoSite($domain, $this->image, max(1, $this->ttlSeconds));
            try {
                $manager->persist($site);
                $manager->flush();
            } catch (UniqueConstraintViolationException) {
                $manager = $this->doctrine->resetManager();

                continue;
            }

            return $this->start($site, $domain);
        }
    }

    public function expireDue(): void
    {
        $manager = $this->doctrine->resetManager();
        $now = new \DateTimeImmutable();
        $sites = $manager->createQueryBuilder()
            ->select('site.id')
            ->from(DemoSite::class, 'site')
            ->where('site.expiresAt <= :now OR (site.expiresAt IS NULL AND site.createdAt <= :legacyCutoff) OR site.status = :failed')
            ->setParameter('now', $now)
            ->setParameter('legacyCutoff', $now->modify('-3 hours'))
            ->setParameter('failed', 'failed')
            ->orderBy('site.createdAt', 'ASC')
            ->getQuery()
            ->getSingleColumnResult();

        $docker = new Orchestration(new LocalImageDockerApi());
        foreach ($sites as $id) {
            try {
                $this->release($docker, $id);
            } catch (\Throwable $exception) {
                $this->logger->error('Could not stop the expired demo. It will be retried.', [
                    'id' => $id,
                    'exception' => $exception,
                ]);
            }
        }
    }

    /** @return array{id: string, domain: string, url: string, container_id: string, expires_at: string} */
    private function start(DemoSite $site, string $domain): array
    {
        $id = $site->getId();
        $router = 'konturcms-demo-'.str_replace('.', '-', $domain);
        $name = $router.'-'.$id;
        $docker = new Orchestration(new LocalImageDockerApi());
        $labels = [
            self::OWNER_LABEL => $id,
            'traefik.enable' => 'true',
            'traefik.docker.network' => $this->network,
            "traefik.http.routers.$router.rule" => "Host(`$domain`)",
            "traefik.http.routers.$router.entrypoints" => 'http',
            "traefik.http.routers.$router.service" => $router,
            "traefik.http.routers.$router-tls.rule" => "Host(`$domain`)",
            "traefik.http.routers.$router-tls.entrypoints" => 'https',
            "traefik.http.routers.$router-tls.tls" => 'true',
            "traefik.http.routers.$router-tls.service" => $router,
            "traefik.http.services.$router.loadbalancer.server.port" => (string) $this->port,
        ];
        if ('' !== $this->certResolver) {
            $labels["traefik.http.routers.$router-tls.tls.certresolver"] = $this->certResolver;
        }

        try {
            $container = $this->doctrine->getManager()->wrapInTransaction(
                function (EntityManagerInterface $manager) use ($docker, $id, $labels, $name): string {
                    $reservation = $manager->find(DemoSite::class, $id, LockMode::PESSIMISTIC_WRITE);
                    if (null === $reservation) {
                        throw new \RuntimeException('The demo reservation expired before deployment.');
                    }

                    $container = $docker->run(
                        $this->image,
                        $name,
                        labels: $labels,
                        network: $this->network,
                        restart: Adapter::RESTART_UNLESS_STOPPED,
                    );
                    $reservation->markRunning($container);

                    return $container;
                },
            );
        } catch (\Throwable $exception) {
            $this->recover($docker, $id);

            throw $exception;
        }

        return [
            'id' => $id,
            'domain' => $domain,
            'url' => 'https://'.$domain,
            'container_id' => $container,
            'expires_at' => $site->getExpiresAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    private function recover(Orchestration $docker, string $id): void
    {
        try {
            $this->release($docker, $id);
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

    private function release(Orchestration $docker, string $id): void
    {
        // Reload the reservation even if an earlier ORM operation closed its manager.
        $manager = $this->doctrine->resetManager();
        $manager->wrapInTransaction(function (EntityManagerInterface $manager) use ($docker, $id): void {
            $site = $manager->find(DemoSite::class, $id, LockMode::PESSIMISTIC_WRITE);
            if (null === $site) {
                return;
            }

            foreach ($docker->list(['label' => self::OWNER_LABEL.'='.$id]) as $container) {
                $docker->remove($container->getId(), true);
            }

            $manager->remove($site);
        });
    }
}
