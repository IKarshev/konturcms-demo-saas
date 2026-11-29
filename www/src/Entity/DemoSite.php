<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'demo_sites')]
#[ORM\UniqueConstraint(name: 'domain', columns: ['domain'])]
#[ORM\Index(name: 'demo_sites_expires_at_idx', columns: ['expires_at'])]
final class DemoSite
{
    #[ORM\Id]
    #[ORM\Column(length: 32, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(length: 64, nullable: true, options: ['fixed' => true])]
    private ?string $containerId = null;

    #[ORM\Column(type: Types::ENUM, options: [
        'values' => ['provisioning', 'running', 'failed'],
        'default' => 'provisioning',
    ])]
    private string $status = 'provisioning';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $expiresAt;

    public function __construct(
        #[ORM\Column(length: 253)]
        private string $domain,
        #[ORM\Column(length: 255)]
        private string $image,
        int $ttlSeconds,
    ) {
        $this->id = bin2hex(random_bytes(16));
        $this->createdAt = new \DateTimeImmutable();
        $this->expiresAt = $this->createdAt->modify(sprintf('+%d seconds', $ttlSeconds));
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function markRunning(string $containerId): void
    {
        $this->containerId = $containerId;
        $this->status = 'running';
    }

    public function markFailed(): void
    {
        $this->status = 'failed';
    }
}
