<?php

namespace App\Tests;

use App\Lead\Input;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LeadControllerTest extends WebTestCase
{
    public function testInvalidFieldsAreReturnedTogether(): void
    {
        $client = self::createClient();
        $token = new \App\Auth\ApiToken(getenv('DEMO_JWT_SECRET') ?: $_ENV['DEMO_JWT_SECRET']);
        $client->jsonRequest('POST', '/lead/add', ['phone' => '7abc9997776655'], ['HTTP_AUTHORIZATION' => 'Bearer '.$token->create(60)]);
        self::assertResponseStatusCodeSame(422);
        $errors = json_decode($client->getResponse()->getContent(), true)['errors'];
        self::assertEqualsCanonicalizing(['name', 'phone', 'email'], array_column($errors, 'field'));
    }

    public function testMissingBearerTokenIsRejectedBeforeValidation(): void
    {
        $client = self::createClient();
        $client->jsonRequest('POST', '/lead/add', []);
        self::assertResponseStatusCodeSame(401);
        self::assertResponseHeaderSame('WWW-Authenticate', 'Bearer');
    }

    public function testInvalidBearerTokenIsRejected(): void
    {
        $client = self::createClient();
        $client->jsonRequest('POST', '/lead/add', [], ['HTTP_AUTHORIZATION' => 'Bearer invalid']);
        self::assertResponseStatusCodeSame(401);
    }

    #[DataProvider('validPhones')]
    public function testPhoneNormalization(string $phone): void
    {
        self::assertSame('79997776655', (new Input(phone: $phone))->phone);
    }

    public static function validPhones(): iterable
    {
        yield [' +7 (999) 777-66-55 '];
        yield ['8 999 777 66 55'];
        yield ['79997776655'];
    }
}
