<?php

namespace App\Tests;

use App\Lead\Bitrix24;
use App\Lead\Input;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class Bitrix24Test extends TestCase
{
    public function testExistingContactIsLinkedToPrimaryDeal(): void
    {
        $requests = [];
        $http = new MockHttpClient(function ($method, $url, $options) use (&$requests) {
            $requests[] = [$url, json_decode($options['body'], true)];
            return new MockResponse(json_encode(['result' => count($requests) === 1 ? ['CONTACT' => [42]] : 99]));
        });
        (new Bitrix24($http, new NullLogger(), 'https://crm.example/rest/test/'))
            ->send(new Input('Иван', '79997776655', 'test@example.com', 'Демо'), 7);
        self::assertCount(2, $requests);
        self::assertStringEndsWith('/crm.deal.add', $requests[1][0]);
        $fields = $requests[1][1]['fields'];
        self::assertSame(42, $fields['CONTACT_ID']);
        self::assertSame(17, $fields['CATEGORY_ID']);
        self::assertSame('Развернуто новое демо', $fields['TITLE']);
        self::assertSame(1, $fields['ASSIGNED_BY_ID']);
        self::assertStringContainsString('ID заявки SaaS: 7', $fields['COMMENTS']);
    }

    public function testNewContactIsAssignedToUserOne(): void
    {
        $requests = [];
        $http = new MockHttpClient(function ($method, $url, $options) use (&$requests) {
            $requests[] = [$url, json_decode($options['body'], true)];
            $result = match (count($requests)) {
                1, 2 => [],
                3 => 42,
                4 => 99,
            };

            return new MockResponse(json_encode(['result' => $result]));
        });

        $bitrix24 = new Bitrix24($http, new NullLogger(), 'https://crm.example/rest/test/');
        self::assertSame(99, $bitrix24->send(new Input('Иван', '79997776655', 'test@example.com'), 7));
        self::assertStringEndsWith('/crm.contact.add', $requests[2][0]);
        self::assertSame(1, $requests[2][1]['fields']['ASSIGNED_BY_ID']);
        self::assertSame(42, $requests[3][1]['fields']['CONTACT_ID']);
    }

    public function testDemoLinkAndExpirationAreAddedToOriginalDeal(): void
    {
        $http = new MockHttpClient(function ($method, $url, $options) {
            self::assertStringEndsWith('/crm.timeline.comment.add', $url);
            $fields = json_decode($options['body'], true)['fields'];
            self::assertSame(99, $fields['ENTITY_ID']);
            self::assertSame('deal', $fields['ENTITY_TYPE']);
            self::assertSame("Демо-площадка: https://demo1.example.com\nДоступна до: 07.12.2026 18:30 +07:00", $fields['COMMENT']);
            return new MockResponse('{"result":123}');
        });
        (new Bitrix24($http, new NullLogger(), 'https://crm.example/rest/test/'))
            ->addDemoLink(99, 'https://demo1.example.com', new \DateTimeImmutable('2026-12-07T18:30:00+07:00'));
    }

    public function testApiFailureIsLoggedWithoutWebhookSecret(): void
    {
        $logger = $this->recordingLogger();
        $http = new MockHttpClient(new MockResponse('{"error":"INVALID_CREDENTIALS"}'));
        (new Bitrix24($http, $logger, 'https://crm.example/rest/secret/'))
            ->send(new Input('Иван', '79997776655', 'test@example.com'), 7);
        self::assertSame('error', $logger->records[0][0]);
        self::assertStringNotContainsString('secret', json_encode($logger->records));
        $context = $logger->records[0][2];
        self::assertSame('INVALID_CREDENTIALS', $context['reason']);
        self::assertSame('EMAIL', $context['lookup_type']);
        self::assertSame(200, $context['http_status']);
    }

    private function recordingLogger(): \Psr\Log\AbstractLogger
    {
        return new class extends \Psr\Log\AbstractLogger {
            public array $records = [];
            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, (string) $message, $context];
            }
        };
    }

    public function testTransportFailureOnPhoneLookupDoesNotExposeUrl(): void
    {
        $logger = $this->recordingLogger();
        $http = new MockHttpClient([
            new MockResponse('{"result":[]}'),
            static function ($method, $url) {
                throw new \Symfony\Component\HttpClient\Exception\TransportException('Could not resolve host for '.$url);
            },
        ]);
        $result = (new Bitrix24($http, $logger, 'https://crm.example/rest/secret/'))
            ->send(new Input('Иван', '79997776655', 'test@example.com'), 22);

        self::assertNull($result);
        self::assertCount(1, $logger->records);
        $context = $logger->records[0][2];
        self::assertSame(22, $context['lead_id']);
        self::assertSame('crm.duplicate.findByComm', $context['method']);
        self::assertSame('PHONE', $context['lookup_type']);
        self::assertSame('dns_failure', $context['reason']);
        self::assertNull($context['http_status']);
        self::assertGreaterThanOrEqual(0, $context['duration_ms']);
        self::assertStringNotContainsString('secret', json_encode($logger->records));
    }

    public function testTimelineHttpErrorDoesNotExposeResponse(): void
    {
        $logger = $this->recordingLogger();
        $http = new MockHttpClient(new MockResponse('{"error":"secret"}', ['http_code' => 503]));
        (new Bitrix24($http, $logger, 'https://crm.example/rest/secret/'))->addDemoLink(99, 'https://demo.example');

        $context = $logger->records[0][2];
        self::assertSame(99, $context['deal_id']);
        self::assertSame('crm.timeline.comment.add', $context['method']);
        self::assertSame(503, $context['http_status']);
        self::assertSame('http_error', $context['reason']);
        self::assertStringNotContainsString('secret', json_encode($logger->records));
    }
}
