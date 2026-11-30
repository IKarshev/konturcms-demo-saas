<?php

namespace App\Tests;

use App\Auth\ApiToken;
use Firebase\JWT\JWT;
use PHPUnit\Framework\TestCase;

final class ApiTokenTest extends TestCase
{
    private const SECRET = 'test-secret-with-at-least-32-bytes';

    public function testIssuedTokenIsAccepted(): void
    {
        $tokens = new ApiToken(self::SECRET);
        $tokens->validate($tokens->create(60));
        $this->addToAssertionCount(1);
    }

    public function testExpiredTokenIsRejected(): void
    {
        $token = JWT::encode(['exp' => time() - 60], self::SECRET, 'HS256');
        $this->expectException(\Firebase\JWT\ExpiredException::class);
        (new ApiToken(self::SECRET))->validate($token);
    }

    public function testOtherSecretIsRejected(): void
    {
        $token = (new ApiToken(self::SECRET))->create(60);
        $this->expectException(\Firebase\JWT\SignatureInvalidException::class);
        (new ApiToken(str_repeat('other', 10)))->validate($token);
    }

    public function testMissingExpirationIsRejected(): void
    {
        $token = JWT::encode(['iss' => 'konturcms-demo-saas', 'aud' => 'lead-api', 'sub' => 'lead:create', 'iat' => time()], self::SECRET, 'HS256');
        $this->expectException(\UnexpectedValueException::class);
        (new ApiToken(self::SECRET))->validate($token);
    }
}
