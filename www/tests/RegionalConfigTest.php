<?php

namespace App\Tests;

use App\Demo\RegionalConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class RegionalConfigTest extends KernelTestCase
{
    public function testOnlyActiveHostsBelongingToThisSiteAreRouted(): void
    {
        $json = json_encode(['version' => 1, 'variables' => [], 'cities' => [
            ['subdomain' => 'nsk', 'default' => true],
            ['subdomain' => 'barnaul', 'default' => false],
            ['subdomain' => 'omsk', 'default' => false, 'active' => false],
        ]], JSON_THROW_ON_ERROR);

        foreach (['demo1.example.test', 'demo2.example.test'] as $domain) {
            self::assertSame([$domain, 'nsk.'.$domain, 'barnaul.'.$domain], RegionalConfig::hosts($domain, $json));
            self::assertSame('Host(`'.$domain.'`) || Host(`nsk.'.$domain.'`) || Host(`barnaul.'.$domain.'`)', RegionalConfig::rule($domain, $json));
        }
    }

    public function testRootIsNotDuplicated(): void
    {
        self::assertSame('Host(`demo1.example.test`)', RegionalConfig::rule('demo1.example.test',
            '{"version":1,"variables":[],"cities":[{"default":true,"subdomain":""}]}'));
    }

    public static function invalidCities(): iterable
    {
        foreach (['', 'www', 'other.example', 'foo`) || Host(`evil', 'UPPER', '-bad', str_repeat('x', 64)] as $slug) {
            yield [['default' => false, 'subdomain' => $slug]];
        }
        yield [['default' => true, 'subdomain' => 'second']];
        yield [['default' => false, 'subdomain' => 'nsk']];
    }

    #[DataProvider('invalidCities')]
    public function testInvalidRulesAreRejected(array $city): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RegionalConfig::rule('demo1.example.test', json_encode(['version' => 1, 'variables' => [], 'cities' => [
            ['default' => true, 'subdomain' => 'nsk'], $city,
        ]], JSON_THROW_ON_ERROR));
    }
}
