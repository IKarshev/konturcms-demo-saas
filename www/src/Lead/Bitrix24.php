<?php

namespace App\Lead;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class Bitrix24
{
    public const ASSIGNED_USER_ID = 1;

    public function __construct(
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

        try {
            $contactId = null;
            foreach (['EMAIL' => $input->email, 'PHONE' => $input->phone] as $type => $value) {
                $result = $this->call('crm.duplicate.findByComm', [
                    'entity_type' => 'CONTACT', 'type' => $type, 'values' => [$value],
                ]);
                $contactId = $result['CONTACT'][0] ?? null;
                if ($contactId) {
                    break;
                }
            }
            $contactId ??= $this->call('crm.contact.add', ['fields' => [
                'NAME' => $input->name, 'OPENED' => 'Y', 'SOURCE_ID' => 'WEB',
                'ASSIGNED_BY_ID' => self::ASSIGNED_USER_ID,
                'PHONE' => [['VALUE' => $input->phone, 'VALUE_TYPE' => 'WORK']],
                'EMAIL' => [['VALUE' => $input->email, 'VALUE_TYPE' => 'WORK']],
            ]]);
            $dealId = $this->call('crm.deal.add', ['fields' => [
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
                throw new \RuntimeException('Invalid Bitrix24 deal ID.');
            }
            $this->logger->info('Primary Bitrix24 deal created.', ['lead_id' => $leadId, 'deal_id' => $dealId]);
            return (int) $dealId;
        } catch (\Throwable $exception) {
            // Like konturcms/demo, CRM failures must not prevent demo provisioning.
            // Do not log exceptions: HTTP errors can contain the secret webhook URL.
            $this->logger->error('Could not create primary Bitrix24 deal.', ['lead_id' => $leadId, 'error_type' => get_class($exception), 'error_code' => $exception->getCode()]);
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

        try {
            $this->call('crm.timeline.comment.add', ['fields' => [
                'ENTITY_TYPE' => 'deal', 'ENTITY_ID' => $dealId,
                'COMMENT' => $comment,
            ]]);
        } catch (\Throwable $exception) {
            $this->logger->error('Could not send demo link to Bitrix24.', ['deal_id' => $dealId]);
        }
    }

    private function call(string $method, array $params): mixed
    {
        $payload = $this->http->request('POST', rtrim($this->webhookUrl, '/').'/'.$method, [
            'json' => $params, 'timeout' => 15, 'max_duration' => 15, 'max_redirects' => 0,
        ])->toArray();
        if (isset($payload['error']) || !isset($payload['result'])) {
            throw new \RuntimeException('Bitrix24 API request failed.');
        }

        return $payload['result'];
    }
}
