<?php

namespace App\Lead;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TimeoutExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class Bitrix24
{
    public const ASSIGNED_USER_ID = 1;

    public function __construct(
        #[Autowire(service: 'bitrix24.http_client')]
        private HttpClientInterface $http,
        private LoggerInterface $logger,
        #[Autowire('%env(BITRIX24_WEBHOOK_URL)%')]
        private string $webhookUrl,
    ) {
    }

    public function send(Input $input, int $leadId): ?int
    {
        if ('' === trim($this->webhookUrl)) {
            return null;
        }

        $diagnostics = [];
        try {
            $contactId = null;
            foreach (['EMAIL' => $input->email, 'PHONE' => $input->phone] as $type => $value) {
                $result = $this->call($diagnostics, 'crm.duplicate.findByComm', [
                    'entity_type' => 'CONTACT', 'type' => $type, 'values' => [$value],
                ]);
                $contactId = $result['CONTACT'][0] ?? null;
                if ($contactId) {
                    break;
                }
            }
            $contactId ??= $this->call($diagnostics, 'crm.contact.add', ['fields' => [
                'NAME' => $input->name, 'OPENED' => 'Y', 'SOURCE_ID' => 'WEB',
                'ASSIGNED_BY_ID' => self::ASSIGNED_USER_ID,
                'PHONE' => [['VALUE' => $input->phone, 'VALUE_TYPE' => 'WORK']],
                'EMAIL' => [['VALUE' => $input->email, 'VALUE_TYPE' => 'WORK']],
            ]]);
            $dealId = $this->call($diagnostics, 'crm.deal.add', ['fields' => [
                'TITLE' => 'Развернуто новое демо',
                'ASSIGNED_BY_ID' => self::ASSIGNED_USER_ID,
                'CATEGORY_ID' => 17,
                'SOURCE_ID' => 'WEB',
                'SOURCE_DESCRIPTION' => 'Первичная заявка на демо KonturCMS',
                'CONTACT_ID' => $contactId,
                'COMMENTS' => implode("\n", [
                    'Первичная сделка', 'ID заявки SaaS: '.$leadId,
                    'Имя: '.$input->name, 'Email: '.$input->email,
                    'Телефон: '.$input->phone, 'О проекте: '.$input->message,
                ]),
            ]]);
            if (!is_numeric($dealId) || (int) $dealId <= 0) {
                $diagnostics['reason'] = 'invalid_deal_id';
                throw new \RuntimeException('Invalid Bitrix24 deal ID.');
            }
            $this->logger->info('Primary Bitrix24 deal created.', ['lead_id' => $leadId, 'deal_id' => $dealId]);
            return (int) $dealId;
        } catch (\Throwable $exception) {
            // Like konturcms/demo, CRM failures must not prevent demo provisioning.
            // Do not log exceptions: HTTP errors can contain the secret webhook URL.
            $this->logger->error('Could not create primary Bitrix24 deal.', ['lead_id' => $leadId] + $diagnostics);
            return null;
        }
    }

    public function addDemoLink(int $dealId, string $url, ?\DateTimeImmutable $expiresAt = null): void
    {
        if ('' === trim($this->webhookUrl)) {
            return;
        }
        $comment = 'Демо-площадка: '.$url;
        if (null !== $expiresAt) {
            $comment .= "\nДоступна до: ".$expiresAt->format('d.m.Y H:i P');
        }

        $diagnostics = [];
        try {
            $this->call($diagnostics, 'crm.timeline.comment.add', ['fields' => [
                'ENTITY_TYPE' => 'deal', 'ENTITY_ID' => $dealId,
                'COMMENT' => $comment,
            ]]);
        } catch (\Throwable $exception) {
            $this->logger->error('Could not send demo link to Bitrix24.', ['deal_id' => $dealId] + $diagnostics);
        }
    }

    private function call(array &$diagnostics, string $method, array $params): mixed
    {
        $diagnostics = ['method' => $method];
        if ('crm.duplicate.findByComm' === $method) {
            $diagnostics['lookup_type'] = $params['type'];
        }

        $start = hrtime(true);
        $response = null;
        try {
            $response = $this->http->request('POST', rtrim($this->webhookUrl, '/').'/'.$method, [
                'json' => $params, 'timeout' => 15, 'max_duration' => 15, 'max_redirects' => 0,
            ]);
            $payload = $response->toArray();
            if (isset($payload['error']) || !isset($payload['result'])) {
                $diagnostics['reason'] = match ($payload['error'] ?? null) {
                    'INVALID_CREDENTIALS', 'ACCESS_DENIED', 'QUERY_LIMIT_EXCEEDED', 'insufficient_scope' => $payload['error'],
                    null => 'missing_result',
                    default => 'api_error',
                };
                throw new \RuntimeException('Bitrix24 API request failed.');
            }

            return $payload['result'];
        } catch (\Throwable $exception) {
            $diagnostics['error_type'] = $exception::class;
            $diagnostics['error_code'] = $exception->getCode();
            $diagnostics['reason'] ??= self::failureReason($exception);
            throw $exception;
        } finally {
            $diagnostics['duration_ms'] = (int) round((hrtime(true) - $start) / 1e6);
            $diagnostics['http_status'] = $response?->getInfo('http_code') ?: null;
        }
    }

    private static function failureReason(\Throwable $exception): string
    {
        if (!$exception instanceof TransportExceptionInterface) {
            return match (true) {
                $exception instanceof HttpExceptionInterface => 'http_error',
                $exception instanceof DecodingExceptionInterface => 'invalid_json',
                default => 'request_failed',
            };
        }

        // Match locally. Never forward the exception message, URL or response body.
        $message = $exception->getMessage();

        return match (true) {
            $exception instanceof TimeoutExceptionInterface,
            1 === preg_match('/timed? out|timeout|max duration/i', $message) => 'timeout',
            1 === preg_match('/could not resolve|getaddrinfo|name resolution|resolve host/i', $message) => 'dns_failure',
            1 === preg_match('/ssl|tls|certificate/i', $message) => 'tls_failure',
            1 === preg_match('/connection refused/i', $message) => 'connection_refused',
            1 === preg_match('/connection reset|broken pipe|empty reply/i', $message) => 'connection_lost',
            1 === preg_match('/failed to connect|network is unreachable/i', $message) => 'connection_failed',
            default => 'transport_error',
        };
    }
}
