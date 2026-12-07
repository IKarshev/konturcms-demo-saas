<?php

namespace App\Demo;

use App\Entity\DemoSite;
use App\Entity\Lead;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final readonly class SalesEmail
{
    public function __construct(
        private MailerInterface $mailer,
        private LoggerInterface $logger,
        #[Autowire('%env(DEMO_MAIL_FROM)%')]
        private string $from,
    ) {
    }

    public function send(Lead $lead, DemoSite $site, string $url, string $login, string $password): void
    {
        $body = implode("\n", [
            'ID заявки SaaS: '.$lead->getId(),
            'Дата заявки: '.$lead->getCreatedAt()->format(DATE_ATOM),
            'Имя: '.$lead->getName(),
            'Email: '.$lead->getEmail(),
            'Телефон: '.$lead->getPhone(),
            'О проекте: '.$lead->getMessage(),
            'ID сделки в Битрикс24: '.($lead->getBitrix24DealId() ?? 'не присвоен'),
            '',
            'ID демо-площадки: '.$site->getId(),
            'Сайт: '.$url,
            'Панель управления: '.$url.'/admin/login',
            'Логин: '.$login,
            'Пароль: '.$password,
            'Доступна до: '.($site->getExpiresAt()?->format(DATE_ATOM) ?? 'срок не указан'),
        ]);

        try {
            $this->mailer->send((new Email())
                ->from($this->from)
                ->to('kirillov@kontur-nsk.ru')
                ->subject('Развернуто новое демо')
                ->text($body)
                ->html($this->renderHtml($lead, $site, $url, $login, $password)));
        } catch (TransportExceptionInterface) {
            $this->logger->error('Could not send the demo notification to sales.', [
                'lead_id' => $lead->getId(),
                'demo_id' => $site->getId(),
            ]);
        }
    }

    private function renderHtml(Lead $lead, DemoSite $site, string $url, string $login, string $password): string
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $name = $escape($lead->getName());
        $email = $escape($lead->getEmail());
        $phone = $escape($lead->getPhone());
        $message = nl2br($escape('' === $lead->getMessage() ? 'Описание проекта не указано.' : $lead->getMessage()), false);
        $leadId = $lead->getId();
        $dealId = $lead->getBitrix24DealId() ?? 'не присвоен';
        $createdAt = $lead->getCreatedAt()->format('d.m.Y H:i P');
        $demoId = $escape($site->getId());
        $expiresAt = $site->getExpiresAt()?->format('d.m.Y H:i P') ?? 'срок не указан';
        $safeUrl = $escape($url);
        $safeLogin = $escape($login);
        $safePassword = $escape($password);

        return <<<HTML
<!doctype html>
<html lang="ru">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;background:#f1f5f9;font-family:Arial,sans-serif;color:#0f172a">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f1f5f9">
<tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:#ffffff;border:1px solid #dbe4f0;border-radius:16px">
<tr><td style="padding:28px 24px;background:#172554;color:#ffffff;border-radius:15px 15px 0 0">
<p style="margin:0 0 12px;color:#bfdbfe;font-size:15px;font-weight:bold">KonturCMS</p>
<h1 style="margin:0;font-size:29px;line-height:1.2">Развернуто новое демо</h1>
<p style="margin:12px 0 0;color:#dbeafe;font-size:14px;line-height:1.5">Заявка №$leadId · $createdAt</p>
</td></tr>
<tr><td style="padding:24px;line-height:1.6;font-size:15px;overflow-wrap:anywhere;word-break:break-word">
<h2 style="margin:0 0 8px;font-size:19px">Контакты клиента</h2>
<p style="margin:0 0 16px"><strong>$name</strong><br>
<a href="mailto:$email" style="color:#1d4ed8">$email</a><br>
<a href="tel:+$phone" style="color:#1d4ed8">+$phone</a></p>

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f8fafc;border-radius:10px">
<tr><td style="padding:14px 16px;font-size:14px;line-height:1.6;overflow-wrap:anywhere;word-break:break-word"><strong>О проекте</strong><br>$message</td></tr>
</table>
<p style="margin:12px 0 0;color:#475569;font-size:14px">ID сделки в Битрикс24: $dealId</p>

<h2 style="margin:24px 0 8px;padding-top:20px;border-top:1px solid #e2e8f0;font-size:19px">Демо-площадка</h2>
<p style="margin:0 0 14px"><a href="$safeUrl" style="color:#1d4ed8">$safeUrl</a><br>
<span style="color:#475569;font-size:14px">Доступна до $expiresAt</span></p>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#eff6ff;border-radius:10px">
<tr><td style="padding:14px 16px;font-size:14px;line-height:1.6;overflow-wrap:anywhere;word-break:break-word">
Логин: <strong style="font-family:monospace">$safeLogin</strong><br>
Пароль: <strong style="font-family:monospace">$safePassword</strong>
</td></tr>
</table>
<table role="presentation" cellspacing="0" cellpadding="0" style="margin-top:16px">
<tr><td bgcolor="#1d4ed8" style="border-radius:8px">
<a href="$safeUrl/admin/login" style="display:inline-block;padding:11px 18px;color:#ffffff;font-weight:bold;text-decoration:none">Открыть панель управления</a>
</td></tr>
</table>
<p style="margin:16px 0 0;color:#475569;font-size:13px">ID демо-площадки: $demoId</p>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
HTML;
    }
}
