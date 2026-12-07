<?php

namespace App\Entity;

use App\Lead\Input;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'leads')]
final class Lead
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\Column(length: 11)]
    private string $phone;

    #[ORM\Column(length: 254)]
    private string $email;

    #[ORM\Column(type: Types::TEXT, length: 16777215)]
    private string $message;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $demoId = null;

    #[ORM\Column(nullable: true)]
    private ?int $bitrix24DealId = null;

    public function recordBitrix24Deal(?int $id): void
    {
        $this->bitrix24DealId = $id;
    }

    public function getBitrix24DealId(): ?int
    {
        return $this->bitrix24DealId;
    }

    public function getId(): int
    {
        return $this->id ?? throw new \LogicException('Lead has not been saved.');
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getPhone(): string
    {
        return $this->phone;
    }

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function hasDemo(): bool
    {
        return null !== $this->demoId;
    }

    public function recordDemo(string $id): void
    {
        $this->demoId = $id;
    }

    public function __construct(Input $input)
    {
        $this->name = $input->name;
        $this->phone = $input->phone;
        $this->email = $input->email;
        $this->message = $input->message;
        $this->createdAt = new \DateTimeImmutable();
    }
}
