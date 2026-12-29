<?php

namespace App\Demo;

use App\Entity\DemoSite;
use App\Entity\Lead;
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
    private const ADMIN_LOGIN = 'demo-admin';
    private const OWNER_LABEL = 'com.konturcms.demo.reservation';

    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly DemoDatabase $database,
        #[Autowire('%env(DEMO_HOST_FILES)%')]
        private readonly string $hostFiles,
        #[Autowire('%env(DEMO_DOCKER_NETWORK)%')]
        private readonly string $network,
        #[Autowire('%env(DEMO_ELASTICSEARCH_HOST)%')]
        private readonly string $elasticsearchHost,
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
        private readonly WelcomeEmail $welcomeEmail,
        private readonly SalesEmail $salesEmail,
        private readonly \App\Lead\Bitrix24 $bitrix24,
        #[Autowire('%env(BITRIX24_WEBHOOK_URL)%')]
        private readonly string $bitrix24WebhookUrl,
    ) {
    }

    public function create(int $leadId): void
    {
        $json = file_get_contents(dirname(__DIR__, 2).'/demo/multiregion.json', false, null, 0, 10485761);
        if (false === $json || strlen($json) > 10485760) {
            throw new \RuntimeException('Cannot read demo/multiregion.json or file exceeds 10 MB.');
        }
        $manager = $this->doctrine->getManager();
        for ($number = 1; ; ++$number) {
            $domain = sprintf('demo%d.%s', $number, $this->baseDomain);
            if (null !== $manager->getRepository(DemoSite::class)->findOneBy(['domain' => $domain])) {
                continue;
            }

            $rule = RegionalConfig::rule($domain, $json);
            $site = new DemoSite($domain, $this->image, max(1, $this->ttlSeconds));
            try {
                $manager->persist($site);
                $manager->flush();
            } catch (UniqueConstraintViolationException) {
                $manager = $this->doctrine->resetManager();

                continue;
            }

            $this->start($site, $domain, $leadId, $json, $rule);

            return;
        }
    }

    public function delete(string $identifier): void
    {
        $manager = $this->doctrine->getManager();
        $site = preg_match('/^[a-f0-9]{32}$/D', $identifier)
            ? $manager->find(DemoSite::class, $identifier)
            : $manager->getRepository(DemoSite::class)->findOneBy(['domain' => $identifier]);
        if (null === $site) {
            throw new \InvalidArgumentException('Demo site not found.');
        }
        $this->release(new Orchestration(new LocalImageDockerApi()), $site->getId());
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

    private function start(DemoSite $site, string $domain, int $leadId, string $json, string $rule): void
    {
        $id = $site->getId();
        $router = 'konturcms-demo-'.str_replace('.', '-', $domain);
        $name = $router.'-'.$id;
        $docker = new Orchestration(new LocalImageDockerApi());
        $labels = [
            self::OWNER_LABEL => $id,
            'traefik.enable' => 'true',
            'traefik.docker.network' => $this->network,
            "traefik.http.routers.$router.rule" => $rule,
            "traefik.http.routers.$router.entrypoints" => 'http',
            "traefik.http.routers.$router.service" => $router,
            "traefik.http.routers.$router-tls.rule" => $rule,
            "traefik.http.routers.$router-tls.entrypoints" => 'https',
            "traefik.http.routers.$router-tls.tls" => 'true',
            "traefik.http.routers.$router-tls.service" => $router,
            "traefik.http.services.$router.loadbalancer.server.port" => (string) $this->port,
        ];
        if ('' !== $this->certResolver) {
            $labels["traefik.http.routers.$router-tls.tls.certresolver"] = $this->certResolver;
        }

        $password = bin2hex(random_bytes(12));
        $url = 'https://'.$domain;
        try {
            $lead = $this->doctrine->getManager()->wrapInTransaction(
                function (EntityManagerInterface $manager) use ($docker, $id, $labels, $name, $url, $leadId, $password, $json): ?Lead {
                    $reservation = $manager->find(DemoSite::class, $id, LockMode::PESSIMISTIC_WRITE);
                    if (null === $reservation) {
                        throw new \RuntimeException('The demo reservation expired before deployment.');
                    }

                    $lead = $manager->find(Lead::class, $leadId, LockMode::PESSIMISTIC_WRITE);
                    if (null === $lead || $lead->hasDemo()) {
                        $manager->remove($reservation);

                        return null;
                    }

                    $vars = $this->database->create($id);
                    $directory = dirname(__DIR__, 2).'/demo/runtime';
                    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                        throw new \RuntimeException('Could not create the demo environment directory.');
                    }
                    if (!copy(dirname($directory).'/laravel.env', "$directory/$id.env")) {
                        throw new \RuntimeException('Could not create the demo environment file.');
                    }
                    $vars['DEMO_BITRIX24_WEBHOOK_URL'] = $this->bitrix24WebhookUrl;
                    $vars['DEMO_ADMIN_LOGIN'] = self::ADMIN_LOGIN;
                    $vars['DEMO_ADMIN_PASSWORD'] = $password;
                    $configFile = "$directory/$id.json";
                    if (file_put_contents($configFile, $json, LOCK_EX) !== strlen($json) || !chmod($configFile, 0600)) {
                        throw new \RuntimeException('Could not save regional configuration.');
                    }
                    $vars['MULTIREGION_CONFIG_PATH'] = '/run/config/multiregion.json';
                    $vars['DEMO_APP_URL'] = $url;
                    $vars['DEMO_ELASTICSEARCH_HOST'] = $this->elasticsearchHost;
                    $vars['DEMO_ELASTICSEARCH_PREFIX'] = 'konturdemo_'.$id;
                    $container = $docker->run(
                        $this->image,
                        $name,
                        command: ['/opt/demo-start.sh'],
                        entrypoint: '/bin/sh',
                        volumes: [
                            'kontur-demo-storage-'.$id.':/var/www/storage',
                            $this->hostFiles."/runtime/$id.json:/run/config/multiregion.json:ro",
                            $this->hostFiles."/runtime/$id.env:/var/www/.env",
                            $this->hostFiles.'/start.sh:/opt/demo-start.sh:ro',
                        ],
                        vars: $vars,
                        labels: $labels,
                        network: $this->network,
                        restart: Adapter::RESTART_UNLESS_STOPPED,
                    );
                    $output = '';
                    $docker->execute($name, ['/bin/sh', '-ec',
                        'for attempt in $(seq 1 450); do if [ -f /var/www/storage/.demo-initialized ] && curl -fsS -o /dev/null http://127.0.0.1/admin/login; then exit 0; fi; sleep 2; done; exit 1',
                    ], $output, timeout: 920);
                    $reservation->markRunning($container);

                    $this->welcomeEmail->send($lead->getEmail(), $url, self::ADMIN_LOGIN, $password);
                    $lead->recordDemo($id);
                    if (null !== $lead->getBitrix24DealId()) {
                        $this->bitrix24->addDemoLink($lead->getBitrix24DealId(), $url, $reservation->getExpiresAt());
                    }

                    return $lead;
                },
            );
        } catch (\Throwable $exception) {
            $this->recover($docker, $id);

            throw $exception;
        }

        if (null !== $lead) {
            $this->salesEmail->send($lead, $site, $url, self::ADMIN_LOGIN, $password);
        }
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

            $this->database->remove($id);
            (new LocalImageDockerApi())->removeStorage($id);
            foreach (['env', 'json'] as $extension) {
                $file = dirname(__DIR__, 2).'/demo/runtime/'.$id.'.'.$extension;
                if (is_file($file) && !unlink($file)) {
                    throw new \RuntimeException('Could not remove the demo runtime file.');
                }
            }
            $manager->remove($site);
        });
    }
}
