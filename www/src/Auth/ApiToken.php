<?php

namespace App\Auth;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class ApiToken
{
    public function __construct(#[Autowire('%env(DEMO_JWT_SECRET)%')] private string $secret)
    {
    }

    private function key(): string
    {
        if (strlen($this->secret) < 32) {
            throw new \RuntimeException('DEMO_JWT_SECRET must contain at least 32 bytes.');
        }
        return $this->secret;
    }

    public function create(int $ttl): string
    {
        if ($ttl < 1 || $ttl > 31536000) {
            throw new \InvalidArgumentException('TTL must be between 1 and 31536000 seconds.');
        }
        $now = time();
        return JWT::encode(['iss' => 'konturcms-demo-saas', 'aud' => 'lead-api', 'sub' => 'lead:create', 'iat' => $now, 'nbf' => $now, 'exp' => $now + $ttl], $this->key(), 'HS256');
    }

    public function validate(string $token): void
    {
        $claims = JWT::decode($token, new Key($this->key(), 'HS256'));
        if (($claims->iss ?? null) !== 'konturcms-demo-saas' || ($claims->aud ?? null) !== 'lead-api' || ($claims->sub ?? null) !== 'lead:create' || !is_int($claims->exp ?? null) || !is_int($claims->iat ?? null) || $claims->iat > time()) {
            throw new \UnexpectedValueException('Invalid API token claims.');
        }
    }
}
