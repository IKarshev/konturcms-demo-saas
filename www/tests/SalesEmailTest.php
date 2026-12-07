<?php

namespace App\Tests;

use App\Demo\SalesEmail;
use App\Entity\DemoSite;
use App\Entity\Lead;
use App\Lead\Input;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class SalesEmailTest extends TestCase
{
    public function testSalesReceivesLeadAndDemoDetails(): void
    {
        $lead = new Lead(new Input('Иван', '79997776655', 'test@example.com', "Описание проекта\n<img src=x>"));
        new \ReflectionProperty(Lead::class, 'id')->setValue($lead, 7);
        $lead->recordBitrix24Deal(99);
        $site = new DemoSite('demo1.example.com', 'demo', 10800);
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::once())->method('send')->with(self::callback(static function (Email $email) use ($site): bool {
            self::assertSame('kirillov@kontur-nsk.ru', $email->getTo()[0]->getAddress());
            self::assertSame('Развернуто новое демо', $email->getSubject());
            foreach ([
                'ID заявки SaaS: 7', 'Дата заявки:', 'Имя: Иван', 'Email: test@example.com', 'Телефон: 79997776655',
                'О проекте: Описание проекта', 'ID сделки в Битрикс24: 99', $site->getId(),
                'Сайт: https://demo1.example.com', 'Панель управления: https://demo1.example.com/admin/login',
                'Логин: demo-admin', 'Пароль: test-password', $site->getExpiresAt()->format(DATE_ATOM),
            ] as $line) {
                self::assertStringContainsString($line, $email->getTextBody());
            }

            self::assertStringContainsString('href="https://demo1.example.com/admin/login"', $email->getHtmlBody());
            self::assertStringContainsString('href="mailto:test@example.com"', $email->getHtmlBody());
            self::assertStringContainsString("Описание проекта<br>\n&lt;img src=x&gt;", $email->getHtmlBody());
            self::assertStringNotContainsString('<img src=x>', $email->getHtmlBody());

            return true;
        }));

        (new SalesEmail($mailer, new NullLogger(), 'demo@example.com'))
            ->send($lead, $site, 'https://demo1.example.com', 'demo-admin', 'test-password');
    }
}
