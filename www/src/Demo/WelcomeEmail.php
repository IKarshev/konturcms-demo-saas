<?php

namespace App\Demo;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final readonly class WelcomeEmail
{
    public function __construct(
        private MailerInterface $mailer,
        #[Autowire('%env(DEMO_MAIL_FROM)%')]
        private string $from,
    ) {
    }

    public function send(string $recipient, string $url, string $login, string $password): void
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl = $escape($url);
        $safeLogin = $escape($login);
        $safePassword = $escape($password);
        $this->mailer->send((new Email())
            ->from($this->from)->to($recipient)
            ->subject('Ваша демо-площадка KonturCMS готова')
            ->text("Ваша демо-площадка готова!\n\nСайт: $url\nВход: $url/admin/login\nЛогин: $login\nПароль: $password\n\nПлощадка доступна временно. Данные доступа предназначены только для вас.")
            ->html(<<<HTML
<!doctype html><html lang="ru"><body style="margin:0;background:#f1f5f9;font-family:Arial,sans-serif;color:#0f172a">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:40px 16px">
<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:100%;background:#fff;border-radius:16px"><tr><td style="padding:36px">
<p style="margin:0 0 24px;color:#2563eb;font-weight:bold;font-size:20px">KonturCMS</p>
<h1 style="font-size:28px;line-height:1.2">Ваша демо-площадка готова</h1>
<p style="line-height:1.6;color:#475569">Знакомьтесь с системой и пробуйте возможности управления сайтом.</p>
<p style="line-height:1.6">Адрес площадки:<br><a href="$safeUrl" style="color:#2563eb">$safeUrl</a></p>
<table role="presentation" width="100%" style="background:#f8fafc;border-radius:8px"><tr><td style="padding:20px;line-height:1.8">Логин: <strong>$safeLogin</strong><br>Пароль: <strong>$safePassword</strong></td></tr></table>
<p style="margin:28px 0"><a href="$safeUrl/admin/login" style="display:inline-block;background:#2563eb;color:white;text-decoration:none;padding:14px 24px;border-radius:8px;font-weight:bold">Войти в панель управления</a></p>
<p style="font-size:13px;line-height:1.6;color:#64748b">Площадка доступна временно. Сохраните это письмо и не передавайте данные доступа другим людям.</p>
</td></tr></table></td></tr></table></body></html>
HTML));
    }
}
